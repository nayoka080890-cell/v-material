<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryNote\StoreDeliveryNoteRequest;
use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\AuditLogger;
use App\Services\DeliveryNoteService;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryNoteController extends Controller
{
    private const WITH = [
        'salesOrder', 'customer', 'warehouse',
        'items.product', 'items.unit', 'items.salesOrderItem', 'items.sources.inventorySource',
    ];

    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
        private readonly DeliveryNoteService $deliveryNoteService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = DeliveryNote::query()->with(['salesOrder', 'customer', 'warehouse'])->withCount('items');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('sales_order_id')) {
            $query->where('sales_order_id', $request->integer('sales_order_id'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        return response()->json($query->latest('delivered_date')->latest('id')->get());
    }

    // Danh sách Sales Order còn có thể giao (chưa hủy, còn ít nhất 1 dòng chưa giao đủ số lượng đã đặt),
    // dùng cho dropdown chọn đơn khi tạo Delivery Note mới. Đơn đã giao đủ toàn bộ (kể cả chỉ mới có
    // Delivery Note "Chờ giao", chưa cần xác nhận) sẽ không còn xuất hiện lại ở đây — tạo phiếu mới cho
    // đơn đó chắc chắn bị từ chối vì vượt số lượng còn lại (xem assertItemsAreValid). Đặt dưới namespace
    // delivery-notes để nhân viên giao hàng không cần thêm quyền 'manage-sales-orders'.
    public function deliverableSalesOrders(Request $request): JsonResponse
    {
        $query = SalesOrder::query()->with(['customer', 'items'])->where('status', '!=', 'cancelled');

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        $salesOrders = $query->latest()->get();
        $delivered = $this->deliveredQuantitiesByItem($salesOrders->flatMap(fn (SalesOrder $so) => $so->items->pluck('id')));

        $deliverable = $salesOrders->filter(fn (SalesOrder $so) => $so->items->contains(
            fn (SalesOrderItem $item) => bccomp((string) $item->quantity, (string) ($delivered[$item->id] ?? '0'), 3) > 0
        ))->values();

        return response()->json($deliverable);
    }

    // Chi tiết 1 Sales Order kèm "đã giao bao nhiêu / còn lại bao nhiêu" theo từng dòng (overview §41).
    public function salesOrderProgress(SalesOrder $salesOrder): JsonResponse
    {
        // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md — Delivery Note phải luôn giao đúng cuộn đã chốt từ lúc lập
        // Sales Order (không còn tự chọn/gợi ý lại), nên cần nạp kèm nguồn đã chọn ở đây.
        $salesOrder->load(['customer', 'items.product', 'items.unit', 'items.sources.inventorySource']);

        $delivered = $this->deliveredQuantitiesByItem($salesOrder->items->pluck('id'));

        $salesOrder->items->each(function (SalesOrderItem $item) use ($delivered) {
            $deliveredQty = bcadd((string) ($delivered[$item->id] ?? '0'), '0', 3);
            $item->delivered_quantity = $deliveredQty;
            $item->remaining_quantity = bcsub((string) $item->quantity, $deliveredQty, 3);
        });

        return response()->json($salesOrder);
    }

    // overview §41: tổng số lượng đã giao (từ mọi Delivery Note chưa hủy) theo từng sales_order_item_id.
    /**
     * @param  \Illuminate\Support\Collection<int, int>  $itemIds
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function deliveredQuantitiesByItem($itemIds)
    {
        return DeliveryNoteItem::query()
            ->whereIn('sales_order_item_id', $itemIds)
            ->whereHas('deliveryNote', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->selectRaw('sales_order_item_id, SUM(quantity) as total')
            ->groupBy('sales_order_item_id')
            ->pluck('total', 'sales_order_item_id');
    }

    public function show(DeliveryNote $deliveryNote): JsonResponse
    {
        return response()->json($deliveryNote->load(self::WITH));
    }

    public function store(StoreDeliveryNoteRequest $request): JsonResponse
    {
        $salesOrder = SalesOrder::with('items.sources')->findOrFail($request->validated('sales_order_id'));

        if ($salesOrder->status === 'cancelled') {
            return response()->json([
                'message' => 'Không thể tạo phiếu giao hàng cho đơn bán hàng đã hủy.',
            ], 409);
        }

        $warehouseId = (int) $request->validated('warehouse_id');
        $items = $request->validated('items');
        $this->deliveryNoteService->assertItemsAreValid($salesOrder, $items, $warehouseId);

        // overview §40: tạo Delivery Note chưa giảm tồn — chỉ ghi nhận dự định giao, remaining_length
        // của inventory_sources và inventory_stocks không bị đụng tới ở đây.
        $deliveryNote = DB::transaction(fn () => $this->deliveryNoteService->create(
            $salesOrder, $warehouseId, $request->validated('delivered_date'), $request->validated('notes'), $items
        ));

        return response()->json($deliveryNote->load(self::WITH), 201);
    }

    // Đây là bước duy nhất thực sự làm giảm tồn kho (overview §40, BR-005 "Confirmed Delivery decreases stock").
    public function confirm(Request $request, DeliveryNote $deliveryNote): JsonResponse
    {
        if ($deliveryNote->status !== 'pending') {
            return response()->json([
                'message' => 'Chỉ có thể xác nhận phiếu giao hàng khi còn ở trạng thái "Chờ giao".',
            ], 409);
        }

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($deliveryNote) {
            $deliveryNote->load(['items.product', 'items.sources']);

            foreach ($deliveryNote->items as $item) {
                if ($item->product->product_type === 'ton') {
                    foreach ($item->sources as $src) {
                        $source = InventorySource::find($src->inventory_source_id);
                        if (bccomp((string) $src->quantity, (string) $source->remaining_length, 3) > 0) {
                            throw ValidationException::withMessages([
                                'items' => ["Cuộn {$source->code} không còn đủ ({$source->remaining_length}) để xác nhận giao."],
                            ]);
                        }

                        $source->decrement('remaining_length', (float) $src->quantity);
                        $this->inventoryService->decrease(
                            $item->product_id, $deliveryNote->warehouse_id, (float) $src->quantity,
                            'delivery', DeliveryNote::class, $deliveryNote->id
                        );
                    }
                } else {
                    $available = (float) (InventoryStock::where('product_id', $item->product_id)
                        ->where('warehouse_id', $deliveryNote->warehouse_id)
                        ->value('quantity') ?? 0);

                    if (bccomp((string) $item->quantity, (string) $available, 3) > 0) {
                        throw ValidationException::withMessages([
                            'items' => ["Không đủ tồn kho để giao sản phẩm \"{$item->product->name}\" (còn {$available})."],
                        ]);
                    }

                    $this->inventoryService->decrease(
                        $item->product_id, $deliveryNote->warehouse_id, (float) $item->quantity,
                        'delivery', DeliveryNote::class, $deliveryNote->id
                    );
                }
            }

            $deliveryNote->update(['status' => 'confirmed']);
        });

        // Task 24 / overview §40/§54: xác nhận giao hàng là nghiệp vụ làm giảm tồn kho thật sự — phải audit.
        $this->auditLogger->record(
            $deliveryNote, $deliveryNote->code, 'confirmed',
            ['status' => 'pending'], ['status' => 'confirmed'],
            $validated['reason'] ?? null, $request->user()?->id
        );

        return response()->json($deliveryNote->load(self::WITH));
    }

    public function cancel(Request $request, DeliveryNote $deliveryNote): JsonResponse
    {
        if ($deliveryNote->status !== 'pending') {
            return response()->json([
                'message' => 'Chỉ có thể hủy phiếu giao hàng khi còn ở trạng thái "Chờ giao".',
            ], 409);
        }

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $deliveryNote->update(['status' => 'cancelled']);
        $this->auditLogger->record(
            $deliveryNote, $deliveryNote->code, 'cancelled',
            ['status' => 'pending'], ['status' => 'cancelled'],
            $validated['reason'] ?? null, $request->user()?->id
        );

        return response()->json($deliveryNote->load(self::WITH));
    }
}
