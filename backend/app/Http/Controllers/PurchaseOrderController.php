<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseOrder\StorePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrder\UpdatePurchaseOrderRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseOrderController extends Controller
{
    private const EDITABLE_STATUS = 'ordered';

    private const WITH = ['supplier', 'warehouse', 'items.product', 'items.unit'];

    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = PurchaseOrder::query()->with(['supplier', 'warehouse', 'items'])->withCount('items');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        return response()->json($query->latest()->get());
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $purchaseOrder = DB::transaction(function () use ($request) {
            // Code depends on the auto-increment id, so create with a temporary unique
            // placeholder first, then set the final formatted code.
            $po = PurchaseOrder::create([
                'code' => 'TMP-'.Str::random(12),
                'supplier_id' => $request->validated('supplier_id'),
                'warehouse_id' => $request->validated('warehouse_id'),
                'expected_delivery_date' => $request->validated('expected_delivery_date'),
            ]);
            $po->update(['code' => 'PO-'.str_pad((string) $po->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($request->validated('items') as $item) {
                $po->items()->create($item);
            }

            return $po;
        });

        return response()->json(
            $purchaseOrder->load(self::WITH),
            201
        );
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return response()->json(
            $purchaseOrder->load(self::WITH)
        );
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        if ($purchaseOrder->status !== self::EDITABLE_STATUS) {
            return response()->json([
                'message' => 'Chỉ có thể chỉnh sửa đơn hàng khi còn ở trạng thái "Đã đặt".',
            ], 409);
        }

        // Task 24 / overview §54: thay đổi quan trọng (supplier/kho/sản phẩm/số lượng/giá) phải được audit.
        $oldValues = $this->purchaseOrderAuditSnapshot($purchaseOrder);

        DB::transaction(function () use ($request, $purchaseOrder) {
            $purchaseOrder->update([
                'supplier_id' => $request->validated('supplier_id'),
                'warehouse_id' => $request->validated('warehouse_id'),
                'expected_delivery_date' => $request->validated('expected_delivery_date'),
            ]);

            // Simplest correct approach for this scope: replace all lines wholesale.
            $purchaseOrder->items()->delete();
            foreach ($request->validated('items') as $item) {
                $purchaseOrder->items()->create($item);
            }
        });

        $purchaseOrder->load(self::WITH);
        $this->auditLogger->record(
            $purchaseOrder, $purchaseOrder->code, 'updated',
            $oldValues, $this->purchaseOrderAuditSnapshot($purchaseOrder),
            $request->validated('reason'), $request->user()?->id
        );

        return response()->json($purchaseOrder);
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        if ($purchaseOrder->status !== self::EDITABLE_STATUS) {
            return response()->json([
                'message' => 'Chỉ có thể hủy đơn hàng khi còn ở trạng thái "Đã đặt".',
            ], 409);
        }

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $purchaseOrder->update(['status' => 'cancelled']);
        $this->auditLogger->record(
            $purchaseOrder, $purchaseOrder->code, 'cancelled',
            ['status' => self::EDITABLE_STATUS], ['status' => 'cancelled'],
            $validated['reason'] ?? null, $request->user()?->id
        );

        return response()->json(
            $purchaseOrder->load(self::WITH)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseOrderAuditSnapshot(PurchaseOrder $purchaseOrder): array
    {
        $purchaseOrder->loadMissing(['supplier', 'warehouse', 'items']);

        return [
            'supplier' => $purchaseOrder->supplier?->name,
            'warehouse' => $purchaseOrder->warehouse?->name,
            'expected_delivery_date' => $purchaseOrder->expected_delivery_date?->format('Y-m-d'),
            'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $item) => [
                'product_id' => $item->product_id,
                'quantity' => (string) $item->quantity,
                'ordered_price' => (string) $item->ordered_price,
            ])->all(),
        ];
    }
}
