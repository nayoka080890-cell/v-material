<?php

namespace App\Http\Controllers;

use App\Http\Requests\WarehouseTransfer\StoreWarehouseTransferRequest;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\WarehouseTransfer;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WarehouseTransferController extends Controller
{
    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = WarehouseTransfer::query()->with(['fromWarehouse', 'toWarehouse', 'items']);

        if ($request->filled('from_warehouse_id')) {
            $query->where('from_warehouse_id', $request->integer('from_warehouse_id'));
        }

        if ($request->filled('to_warehouse_id')) {
            $query->where('to_warehouse_id', $request->integer('to_warehouse_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('transferred_date', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('transferred_date', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest('transferred_date')->latest('id')->get());
    }

    public function show(WarehouseTransfer $warehouseTransfer): JsonResponse
    {
        return response()->json(
            $warehouseTransfer->load(['fromWarehouse', 'toWarehouse', 'items.product', 'items.inventorySource'])
        );
    }

    public function store(StoreWarehouseTransferRequest $request): JsonResponse
    {
        $transfer = DB::transaction(function () use ($request) {
            $fromWarehouseId = $request->validated('from_warehouse_id');
            $toWarehouseId = $request->validated('to_warehouse_id');

            $transfer = WarehouseTransfer::create([
                'code' => 'TMP-'.Str::random(12),
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
                'transferred_date' => $request->validated('transferred_date'),
                'notes' => $request->validated('notes'),
            ]);
            $transfer->update(['code' => 'WT-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($request->validated('items') as $itemData) {
                $product = Product::findOrFail($itemData['product_id']);
                $quantity = (float) $itemData['quantity'];
                $sourceId = $itemData['inventory_source_id'] ?? null;

                if ($product->product_type === 'ton') {
                    if (! $sourceId) {
                        throw ValidationException::withMessages([
                            'items' => ['Sản phẩm tôn phải chọn cuộn cụ thể để chuyển kho.'],
                        ]);
                    }
                    $this->transferCoil($product, $sourceId, $fromWarehouseId, $toWarehouseId, $quantity, $transfer);
                } else {
                    if ($sourceId) {
                        throw ValidationException::withMessages([
                            'items' => ['Chỉ sản phẩm tôn mới được chọn cuộn cụ thể.'],
                        ]);
                    }
                    $this->transferStock($product, $fromWarehouseId, $toWarehouseId, $quantity, $transfer);
                }

                $transfer->items()->create([
                    'product_id' => $product->id,
                    'inventory_source_id' => $sourceId,
                    'quantity' => $quantity,
                ]);
            }

            return $transfer;
        });

        return response()->json(
            $transfer->load(['fromWarehouse', 'toWarehouse', 'items.product', 'items.inventorySource']),
            201
        );
    }

    private function transferCoil(Product $product, int $sourceId, int $fromWarehouseId, int $toWarehouseId, float $quantity, WarehouseTransfer $transfer): void
    {
        $source = InventorySource::where('id', $sourceId)->where('warehouse_id', $fromWarehouseId)->first();
        if (! $source) {
            throw ValidationException::withMessages(['items' => ['Cuộn không thuộc kho nguồn.']]);
        }

        if (bccomp((string) $quantity, (string) $source->remaining_length, 3) > 0) {
            throw ValidationException::withMessages(['items' => ['Số lượng chuyển vượt quá số mét còn lại của cuộn.']]);
        }

        // overview/11-return-transfer-adjustment.md §50 — source identity must not be lost.
        if (bccomp((string) $quantity, (string) $source->remaining_length, 3) === 0) {
            // Full transfer: same row, same code — identity is literally unchanged.
            $source->update(['warehouse_id' => $toWarehouseId]);
        } else {
            // Partial transfer: split off a new, linked source for the moved portion.
            $estimatedWeight = round(($quantity / (float) $source->original_length) * (float) $source->original_weight, 3);
            $source->decrement('remaining_length', $quantity);

            $newSource = InventorySource::create([
                'code' => 'TMP-'.Str::random(12),
                'product_id' => $product->id,
                'warehouse_id' => $toWarehouseId,
                'purchase_receiving_item_id' => $source->purchase_receiving_item_id,
                'parent_source_id' => $source->id,
                'original_length' => $quantity,
                'original_weight' => $estimatedWeight,
                'remaining_length' => $quantity,
                'purchase_price_per_kg' => $source->purchase_price_per_kg,
            ]);
            $newSource->update(['code' => 'C'.str_pad((string) $newSource->id, 6, '0', STR_PAD_LEFT)]);
        }

        $this->inventoryService->decrease($product->id, $fromWarehouseId, $quantity, 'warehouse_transfer', WarehouseTransfer::class, $transfer->id);
        $this->inventoryService->increase($product->id, $toWarehouseId, $quantity, 'warehouse_transfer', WarehouseTransfer::class, $transfer->id);
    }

    private function transferStock(Product $product, int $fromWarehouseId, int $toWarehouseId, float $quantity, WarehouseTransfer $transfer): void
    {
        $available = (float) (InventoryStock::where('product_id', $product->id)
            ->where('warehouse_id', $fromWarehouseId)
            ->value('quantity') ?? 0);

        if (bccomp((string) $quantity, (string) $available, 3) > 0) {
            throw ValidationException::withMessages([
                'items' => ["Không đủ tồn kho tại kho nguồn để chuyển ({$product->name})."],
            ]);
        }

        $this->inventoryService->decrease($product->id, $fromWarehouseId, $quantity, 'warehouse_transfer', WarehouseTransfer::class, $transfer->id);
        $this->inventoryService->increase($product->id, $toWarehouseId, $quantity, 'warehouse_transfer', WarehouseTransfer::class, $transfer->id);
    }
}
