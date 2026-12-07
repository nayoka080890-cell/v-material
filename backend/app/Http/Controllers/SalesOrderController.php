<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalesOrder\StoreSalesOrderRequest;
use App\Http\Requests\SalesOrder\UpdateSalesOrderRequest;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use App\Services\DeliveryNoteService;
use App\Services\TonSourceAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesOrderController extends Controller
{
    private const EDITABLE_STATUS = 'pending';

    public function __construct(
        private readonly TonSourceAllocationService $tonSourceAllocationService,
        private readonly AuditLogger $auditLogger,
        private readonly DeliveryNoteService $deliveryNoteService,
    ) {
    }

    private const WITH = [
        'customer', 'items.product', 'items.unit', 'items.sources.inventorySource',
        // Task "Thanh toán ngay": để UI biết đơn vừa tạo đã được thu tiền hay chưa (phiếu thu nào, số tiền).
        'paymentAllocations.customerPayment',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = SalesOrder::query()->with(['customer', 'items'])->withCount('items');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('customer_search')) {
            $search = $request->string('customer_search');
            $query->whereHas('customer', fn ($q) => $q->where('name', 'like', "%{$search}%"));
        }

        $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest()->get());
    }

    // Task 15 (giá bán đề xuất + giá gần nhất của khách) và Task 16 (tồn kho khả dụng + thiếu hụt),
    // dùng khi tạo/sửa dòng Sales Order. Chỉ hiển thị thông tin tham khảo — nhân viên vẫn tự quyết định (BR-005, BR-006, BR-007).
    public function pricingInfo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $product = Product::findOrFail($validated['product_id']);

        // overview/08-sales.md §34: selling_price > 0 thì dùng, ngược lại đề xuất purchase cost × 110%.
        $suggestedPrice = (float) $product->selling_price > 0
            ? (string) $product->selling_price
            : bcmul((string) $product->purchase_price, '1.10', 2);

        // overview/08-sales.md §36 / BR-007: giá gần nhất khách đã mua sản phẩm này, chỉ mang tính tham khảo.
        $recentCustomerPrice = null;
        if (! empty($validated['customer_id'])) {
            $recentCustomerPrice = SalesOrderItem::query()
                ->where('product_id', $product->id)
                ->whereHas('salesOrder', fn ($q) => $q
                    ->where('customer_id', $validated['customer_id'])
                    ->where('status', '!=', 'cancelled'))
                ->latest('id')
                ->value('selling_price');
        }

        // overview/08-sales.md §37: tôn quản lý theo cuộn (inventory_sources), hàng thường theo inventory_stocks.
        // bcadd(..., 0, 3) just normalizes the raw SUM() result (float/int) into a fixed-scale decimal string.
        $availableQuantity = $product->product_type === 'ton'
            ? bcadd((string) InventorySource::query()
                ->where('product_id', $product->id)
                ->where('remaining_length', '>', 0)
                ->sum('remaining_length'), '0', 3)
            : bcadd((string) InventoryStock::query()->where('product_id', $product->id)->sum('quantity'), '0', 3);

        // BR-005: thiếu hàng chỉ cảnh báo, không tự động xử lý.
        $shortage = null;
        if (! empty($validated['quantity'])) {
            $diff = bcsub((string) $validated['quantity'], $availableQuantity, 3);
            $shortage = bccomp($diff, '0', 3) > 0 ? $diff : '0.000';
        }

        return response()->json([
            'product_id' => $product->id,
            'suggested_price' => $suggestedPrice,
            'recent_customer_price' => $recentCustomerPrice,
            'available_quantity' => $availableQuantity,
            'shortage' => $shortage,
        ]);
    }

    // Task 17 / overview/06-special-product-groups.md §24 — tôn source allocation.
    public function sourceAllocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $product = Product::findOrFail($validated['product_id']);

        if ($product->product_type !== 'ton') {
            throw ValidationException::withMessages([
                'product_id' => ['Chỉ sản phẩm tôn mới có gợi ý nguồn theo cuộn.'],
            ]);
        }

        $result = $this->tonSourceAllocationService->suggest($product, (string) $validated['quantity']);

        return response()->json([
            'product_id' => $product->id,
            'requested_quantity' => bcadd((string) $validated['quantity'], '0', 3),
            ...$result,
        ]);
    }

    public function store(StoreSalesOrderRequest $request): JsonResponse
    {
        $items = $request->validated('items');
        $this->assertTonSourcesAreValid($items);
        $payment = $request->validated('payment');
        $deliverLater = (bool) $request->validated('deliver_later');

        $deliveryNote = null;

        // BR-004: tạo Sales Order không làm giảm tồn kho — sources chỉ là reservation tham khảo,
        // remaining_length của inventory_sources không bị đụng tới ở đây. Phiếu giao hàng tự động tạo
        // bên dưới cũng không giảm tồn (chỉ confirm() mới giảm), nên vẫn an toàn khi gộp vào đây.
        $salesOrder = DB::transaction(function () use ($request, $items, $payment, $deliverLater, &$deliveryNote) {
            // Code depends on the auto-increment id, so create with a temporary unique
            // placeholder first, then set the final formatted code.
            $so = SalesOrder::create([
                'code' => 'TMP-'.Str::random(12),
                'customer_id' => $request->validated('customer_id'),
                'notes' => $request->validated('notes'),
            ]);
            $so->update(['code' => 'SO-'.str_pad((string) $so->id, 6, '0', STR_PAD_LEFT)]);

            $this->createItemsWithSources($so, $items);

            // Thanh toán ngay khi lập phiếu bán (tùy chọn) — cùng transaction với tạo đơn để tránh
            // trạng thái dữ liệu nửa chừng (đơn được lưu nhưng phiếu thu lưu thất bại hoặc ngược lại).
            if (! empty($payment['amount'])) {
                $this->createQuickPayment($so, (string) $payment['amount'], $payment['method'] ?? null);
            }

            if (! $deliverLater) {
                $deliveryNote = $this->autoGenerateDeliveryNote($so);
            }

            return $so;
        });

        $salesOrder->load(self::WITH);
        if ($deliveryNote) {
            $salesOrder->setRelation('deliveryNote', $deliveryNote->load(['warehouse', 'items.product', 'items.unit']));
        }

        return response()->json($salesOrder, 201);
    }

    // Tự động tạo Delivery Note (giao đủ số lượng từng dòng) ngay sau khi tạo đơn, trừ khi nhân viên
    // tick "Giao hàng sau". Sales Order chưa có field chọn kho, nên tạm dùng kho active đầu tiên trong
    // hệ thống — nếu chưa có kho nào, hoặc không có dòng nào có thể tự động giao, chỉ bỏ qua bước này
    // (đơn hàng vẫn được lưu bình thường, nhân viên tự tạo Delivery Note thủ công sau).
    private function autoGenerateDeliveryNote(SalesOrder $salesOrder): ?DeliveryNote
    {
        $warehouse = Warehouse::where('status', 'active')->orderBy('id')->first();
        if (! $warehouse) {
            return null;
        }

        $salesOrder->load(['items.sources', 'items.product']);

        $dnItems = [];
        foreach ($salesOrder->items as $soItem) {
            // tasks_addition/phase07/task_28.md — "bán nguyên cuộn theo kg": quantity của dòng này là
            // KG trong khi nguồn (cuộn) đã chốt lưu theo MÉT — hai đại lượng không cùng đơn vị nên chưa
            // thể tự đối chiếu số lượng giao ở đây; bỏ qua, nhân viên tự tạo Delivery Note cho dòng này.
            if ($this->isWholeCoilKgSaleItem($soItem)) {
                continue;
            }

            $dnItems[] = [
                'sales_order_item_id' => $soItem->id,
                'quantity' => (string) $soItem->quantity,
            ];
        }

        if (empty($dnItems)) {
            return null;
        }

        // Nếu kho đầu tiên này không khớp với cuộn tôn đã chốt cho 1 dòng nào đó, để lỗi này nổi lên và
        // rollback luôn cả việc tạo đơn — nhân viên cần tick "Giao hàng sau" rồi tự tạo Delivery Note
        // đúng kho ở trang riêng (quyết định nghiệp vụ: không âm thầm bỏ qua trường hợp này).
        $this->deliveryNoteService->assertItemsAreValid($salesOrder, $dnItems, $warehouse->id);

        return $this->deliveryNoteService->create($salesOrder, $warehouse->id, now()->toDateString(), null, $dnItems);
    }

    private function isWholeCoilKgSaleItem(SalesOrderItem $soItem): bool
    {
        $product = $soItem->product;

        return $product
            && $product->purchase_unit_id !== null
            && (int) $soItem->unit_id === (int) $product->purchase_unit_id
            && (int) $soItem->unit_id !== (int) $product->sale_unit_id;
    }

    public function show(SalesOrder $salesOrder): JsonResponse
    {
        return response()->json(
            $salesOrder->load(self::WITH)
        );
    }

    // "Issue order" print page: tổng hợp số liệu công nợ để in phiếu xuất hàng — cùng công thức với
    // CustomerPaymentController@salesOrderTotal/@allocatedToOrder (overview §44), chỉ gộp lại cho 1 đơn.
    public function issueInfo(SalesOrder $salesOrder): JsonResponse
    {
        $salesOrder->load(self::WITH);

        $orderTotal = $salesOrder->totalAmount();
        $paidAmount = $this->allocatedToOrder($salesOrder->id);

        // Nợ cũ: công nợ còn lại của khách từ các đơn KHÁC (chưa hủy), không tính đơn đang xem.
        $previousDebt = '0.00';
        SalesOrder::query()
            ->with('items')
            ->where('customer_id', $salesOrder->customer_id)
            ->where('id', '!=', $salesOrder->id)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->each(function (SalesOrder $other) use (&$previousDebt) {
                $remaining = bcsub($other->totalAmount(), $this->allocatedToOrder($other->id), 2);
                if (bccomp($remaining, '0', 2) > 0) {
                    $previousDebt = bcadd($previousDebt, $remaining, 2);
                }
            });

        $grandTotal = bcadd($orderTotal, $previousDebt, 2);

        return response()->json([
            'sales_order' => $salesOrder,
            'order_total' => $orderTotal,
            'previous_debt' => $previousDebt,
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'remaining_balance' => bcsub($grandTotal, $paidAmount, 2),
        ]);
    }

    private function allocatedToOrder(int $salesOrderId): string
    {
        return bcadd((string) CustomerPaymentAllocation::where('sales_order_id', $salesOrderId)->sum('amount'), '0', 2);
    }

    public function update(UpdateSalesOrderRequest $request, SalesOrder $salesOrder): JsonResponse
    {
        if ($salesOrder->status !== self::EDITABLE_STATUS) {
            return response()->json([
                'message' => 'Chỉ có thể chỉnh sửa đơn hàng khi còn ở trạng thái "Chờ xử lý".',
            ], 409);
        }

        // update() thay toàn bộ dòng hàng (xóa rồi tạo lại) — delivery_note_items.sales_order_item_id
        // dùng restrictOnDelete() nên không thể xóa 1 dòng đã có Delivery Note tham chiếu (kể cả phiếu
        // tự động tạo lúc lập đơn). Chặn sớm ở đây để trả lỗi rõ ràng thay vì để DB ném exception.
        $hasLinkedDeliveryNotes = DeliveryNoteItem::whereIn('sales_order_item_id', $salesOrder->items()->pluck('id'))->exists();
        if ($hasLinkedDeliveryNotes) {
            return response()->json([
                'message' => 'Không thể chỉnh sửa đơn hàng đã có phiếu giao hàng liên kết. Vui lòng hủy phiếu giao hàng trước.',
            ], 409);
        }

        $items = $request->validated('items');
        $this->assertTonSourcesAreValid($items);

        // Task 24 / overview §52/§54: Sales Order edit (quantity/product/price/customer) phải được audit.
        $oldValues = $this->salesOrderAuditSnapshot($salesOrder);

        DB::transaction(function () use ($request, $items, $salesOrder) {
            $salesOrder->update([
                'customer_id' => $request->validated('customer_id'),
                'notes' => $request->validated('notes'),
            ]);

            // Simplest correct approach for this scope: replace all lines wholesale.
            // sales_order_item_sources cascade-deletes with their parent item (FK cascadeOnDelete).
            $salesOrder->items()->delete();
            $this->createItemsWithSources($salesOrder, $items);
        });

        $salesOrder->load(self::WITH);
        $this->auditLogger->record(
            $salesOrder, $salesOrder->code, 'updated',
            $oldValues, $this->salesOrderAuditSnapshot($salesOrder),
            $request->validated('reason'), $request->user()?->id
        );

        return response()->json($salesOrder);
    }

    public function cancel(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        if ($salesOrder->status !== self::EDITABLE_STATUS) {
            return response()->json([
                'message' => 'Chỉ có thể hủy đơn hàng khi còn ở trạng thái "Chờ xử lý".',
            ], 409);
        }

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $salesOrder->update(['status' => 'cancelled']);
        $this->auditLogger->record(
            $salesOrder, $salesOrder->code, 'cancelled',
            ['status' => self::EDITABLE_STATUS], ['status' => 'cancelled'],
            $validated['reason'] ?? null, $request->user()?->id
        );

        return response()->json(
            $salesOrder->load(self::WITH)
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function assertTonSourcesAreValid(array $items): void
    {
        foreach ($items as $item) {
            $product = Product::findOrFail($item['product_id']);
            $sources = $item['sources'] ?? [];

            if ($product->product_type !== 'ton') {
                if (! empty($sources)) {
                    throw ValidationException::withMessages([
                        'items' => ['Chỉ sản phẩm tôn mới được chọn nguồn (cuộn) cụ thể.'],
                    ]);
                }

                continue;
            }

            // overview §24 / BR-009: tôn phải chọn cuộn cụ thể để giữ được source traceability.
            if (empty($sources)) {
                throw ValidationException::withMessages([
                    'items' => ["Sản phẩm tôn \"{$product->name}\" phải chọn nguồn (cuộn) cụ thể."],
                ]);
            }

            // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.1/7.1 — select gộp "Sản phẩm + Cuộn" chỉ cho
            // chọn đích danh đúng 1 cuộn/lô mỗi dòng (không còn gợi ý/ghép nhiều cuộn trong 1 dòng nữa).
            if (count($sources) !== 1) {
                throw ValidationException::withMessages([
                    'items' => ["Sản phẩm tôn \"{$product->name}\" chỉ được chọn đúng 1 cuộn/lô cho mỗi dòng — cần bán thêm cuộn khác thì thêm dòng mới."],
                ]);
            }

            $src = $sources[0];
            $source = InventorySource::find($src['inventory_source_id']);
            if (! $source || $source->product_id !== $product->id) {
                throw ValidationException::withMessages([
                    'items' => ["Nguồn đã chọn không thuộc sản phẩm \"{$product->name}\"."],
                ]);
            }

            // tasks_addition/phase07/task_28.md — Kiểu 1: bán nguyên cuộn theo kg (đơn vị dòng =
            // purchase_unit_id của Product, khác sale_unit_id dùng cho bán theo mét).
            $isWholeCoilKgSale = $product->purchase_unit_id !== null
                && (int) $item['unit_id'] === (int) $product->purchase_unit_id
                && (int) $item['unit_id'] !== (int) $product->sale_unit_id;

            if ($isWholeCoilKgSale) {
                // Bắt buộc bán trọn 100% remaining_length của cuộn (mục 4.2) — không cho bán 1 phần theo kg.
                if (bccomp((string) $src['quantity'], (string) $source->remaining_length, 3) !== 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Bán theo kg phải chọn trọn vẹn cuộn {$source->code} (còn {$source->remaining_length}m), không được bán một phần."],
                    ]);
                }

                continue;
            }

            if (bccomp((string) $src['quantity'], (string) $source->remaining_length, 3) > 0) {
                throw ValidationException::withMessages([
                    'items' => ["Số lượng chọn từ cuộn {$source->code} vượt quá lượng còn lại ({$source->remaining_length})."],
                ]);
            }

            if (bccomp((string) $src['quantity'], (string) $item['quantity'], 3) !== 0) {
                throw ValidationException::withMessages([
                    'items' => ["Số lượng nguồn đã chọn phải khớp với số lượng dòng hàng \"{$product->name}\"."],
                ]);
            }

            // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 4 — tôn đã cắt (có `length` = độ dài/tấm) chỉ bán
            // được theo tấm nguyên: số mét bán phải là bội số nguyên của độ dài/tấm.
            if ($product->length !== null && bccomp((string) $product->length, '0', 3) > 0) {
                $remainder = bcmod((string) $item['quantity'], (string) $product->length, 3);
                if (bccomp($remainder, '0', 3) !== 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Sản phẩm \"{$product->name}\" chỉ bán theo tấm nguyên (mỗi tấm {$product->length}m) — số mét phải là bội số của {$product->length}m."],
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function createItemsWithSources(SalesOrder $salesOrder, array $items): void
    {
        foreach ($items as $item) {
            $sources = $item['sources'] ?? [];
            unset($item['sources']);

            $soItem = $salesOrder->items()->create($item);

            foreach ($sources as $src) {
                $soItem->sources()->create([
                    'inventory_source_id' => $src['inventory_source_id'],
                    'quantity' => $src['quantity'],
                ]);
            }
        }
    }

    // Thanh toán ngay khi lập phiếu bán — tạo 1 Customer Payment thật (tra cứu được ở module Thanh toán
    // khách hàng) và phân bổ toàn bộ cho đơn vừa tạo. Nếu khách đưa dư tiền so với tổng hóa đơn, phần dư chỉ
    // được trả lại khách tại quầy — hệ thống chỉ ghi nhận tối đa bằng tổng hóa đơn (không tạo số dư ứng trước).
    private function createQuickPayment(SalesOrder $salesOrder, string $amountGiven, ?string $method): void
    {
        $salesOrder->loadMissing('items');
        $total = $salesOrder->totalAmount();
        $recordedAmount = bccomp($amountGiven, $total, 2) > 0 ? $total : $amountGiven;

        if (bccomp($recordedAmount, '0', 2) <= 0) {
            return;
        }

        $payment = CustomerPayment::create([
            'code' => 'TMP-'.Str::random(12),
            'customer_id' => $salesOrder->customer_id,
            'amount' => $recordedAmount,
            'payment_date' => now()->toDateString(),
            'method' => $method,
            'notes' => 'Thanh toán ngay khi lập đơn '.$salesOrder->code,
        ]);
        $payment->update(['code' => 'CP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);

        $payment->allocations()->create([
            'sales_order_id' => $salesOrder->id,
            'amount' => $recordedAmount,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function salesOrderAuditSnapshot(SalesOrder $salesOrder): array
    {
        $salesOrder->loadMissing(['customer', 'items']);

        return [
            'customer' => $salesOrder->customer?->name,
            'items' => $salesOrder->items->map(fn (SalesOrderItem $item) => [
                'product_id' => $item->product_id,
                'quantity' => (string) $item->quantity,
                'selling_price' => (string) $item->selling_price,
                'discount' => (string) $item->discount,
            ])->all(),
        ];
    }
}
