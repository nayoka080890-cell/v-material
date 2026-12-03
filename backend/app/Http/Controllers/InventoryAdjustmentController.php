<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use App\Models\InventoryAdjustment;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryAdjustmentController extends Controller
{
    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = InventoryAdjustment::query()->with(['product', 'warehouse', 'inventorySource', 'user']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest()->get());
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        $adjustment = DB::transaction(function () use ($request) {
            $product = Product::findOrFail($request->validated('product_id'));
            $warehouseId = $request->validated('warehouse_id');
            $sourceId = $request->validated('inventory_source_id');
            $change = (float) $request->validated('quantity_change');

            if ($change === 0.0) {
                throw ValidationException::withMessages(['quantity_change' => ['Giá trị điều chỉnh phải khác 0.']]);
            }

            if ($sourceId && $product->product_type !== 'ton') {
                throw ValidationException::withMessages(['inventory_source_id' => ['Chỉ sản phẩm tôn mới được chọn cuộn cụ thể.']]);
            }

            if ($sourceId) {
                $source = InventorySource::where('id', $sourceId)->where('warehouse_id', $warehouseId)->first();
                if (! $source) {
                    throw ValidationException::withMessages(['inventory_source_id' => ['Cuộn không thuộc kho đã chọn.']]);
                }

                $before = (float) $source->remaining_length;
                $after = $before + $change;
                if ($after < 0) {
                    throw ValidationException::withMessages(['quantity_change' => ['Số lượng sau điều chỉnh không được âm.']]);
                }

                // Source (meter) is Tôn's real stock unit — kept independent of the kg-based inventory_stocks aggregate (see Task 11 notes).
                $source->update(['remaining_length' => $after]);
            } else {
                $before = (float) (InventoryStock::where('product_id', $product->id)
                    ->where('warehouse_id', $warehouseId)
                    ->value('quantity') ?? 0);
                $after = $before + $change;
                if ($after < 0) {
                    throw ValidationException::withMessages(['quantity_change' => ['Số lượng sau điều chỉnh không được âm.']]);
                }
            }

            $adjustment = InventoryAdjustment::create([
                'code' => 'TMP-'.Str::random(12),
                'product_id' => $product->id,
                'warehouse_id' => $warehouseId,
                'inventory_source_id' => $sourceId,
                'quantity_before' => $before,
                'quantity_change' => $change,
                'quantity_after' => $after,
                'reason' => $request->validated('reason'),
                'user_id' => $request->user()->id,
            ]);
            $adjustment->update(['code' => 'ADJ-'.str_pad((string) $adjustment->id, 6, '0', STR_PAD_LEFT)]);

            if (! $sourceId) {
                $type = 'inventory_adjustment';
                if ($change > 0) {
                    $this->inventoryService->increase($product->id, $warehouseId, $change, $type, InventoryAdjustment::class, $adjustment->id);
                } else {
                    $this->inventoryService->decrease($product->id, $warehouseId, abs($change), $type, InventoryAdjustment::class, $adjustment->id);
                }
            }

            return $adjustment;
        });

        return response()->json(
            $adjustment->load(['product', 'warehouse', 'inventorySource', 'user']),
            201
        );
    }
}
