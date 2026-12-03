<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseReceiving\StorePurchaseReceivingRequest;
use App\Models\InventorySource;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseReceiving;
use App\Models\PurchaseReceivingItem;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseReceivingController extends Controller
{
    private const RECEIVABLE_STATUSES = ['ordered', 'partially_received'];

    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = PurchaseReceiving::query()->with(['purchaseOrder', 'supplier', 'warehouse', 'items']);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        if ($request->filled('purchase_order_id')) {
            $query->where('purchase_order_id', $request->integer('purchase_order_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('received_date', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('received_date', '<=', $request->string('date_to'));
        }

        // overview/15-statuses.md §64: chưa thanh toán / đang thanh toán / đã thanh toán.
        if ($request->filled('payment_status')) {
            match ($request->string('payment_status')->toString()) {
                'unpaid' => $query->where('prepaid_amount', '<=', 0),
                'partial' => $query->where('prepaid_amount', '>', 0)->whereColumn('prepaid_amount', '<', 'total_amount'),
                'paid' => $query->whereColumn('prepaid_amount', '>=', 'total_amount'),
                default => null,
            };
        }

        return response()->json($query->latest('received_date')->latest('id')->get());
    }

    public function show(PurchaseReceiving $purchaseReceiving): JsonResponse
    {
        return response()->json(
            $purchaseReceiving->load([
                'purchaseOrder', 'supplier', 'warehouse',
                'items.product', 'items.unit', 'items.coils', 'items.bundles',
            ])
        );
    }

    public function store(StorePurchaseReceivingRequest $request): JsonResponse
    {
        [$receiving, $warnings] = DB::transaction(function () use ($request) {
            $po = PurchaseOrder::with('items')->findOrFail($request->validated('purchase_order_id'));

            if (! in_array($po->status, self::RECEIVABLE_STATUSES, true)) {
                abort(409, 'Chỉ có thể nhận hàng khi đơn còn ở trạng thái "Đã đặt" hoặc "Đang nhận".');
            }

            $receiving = PurchaseReceiving::create([
                'code' => 'TMP-'.Str::random(12),
                'purchase_order_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'warehouse_id' => $po->warehouse_id,
                'received_date' => $request->validated('received_date'),
                'prepaid_amount' => $request->validated('prepaid_amount') ?? 0,
                'payment_due_date' => $request->validated('payment_due_date'),
                'notes' => $request->validated('notes'),
            ]);
            $receiving->update(['code' => 'PR-'.str_pad((string) $receiving->id, 6, '0', STR_PAD_LEFT)]);

            $totalAmount = 0;
            $warnings = [];

            foreach ($request->validated('items') as $itemData) {
                $poItem = $po->items->firstWhere('id', $itemData['purchase_order_item_id']);
                if (! $poItem) {
                    throw ValidationException::withMessages([
                        'items' => ['Dòng hàng không thuộc đơn đặt hàng đã chọn.'],
                    ]);
                }

                $product = Product::findOrFail($poItem->product_id);
                [$receivedQuantity, $pricingQuantity, $lineAmount, $coils, $bundles] = $this->computeLine($product, $itemData);

                $receivingItem = $receiving->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'product_id' => $product->id,
                    'unit_id' => $poItem->unit_id,
                    'received_quantity' => $receivedQuantity,
                    'pricing_quantity' => $pricingQuantity,
                    'actual_price' => $itemData['actual_price'],
                    'line_amount' => $lineAmount,
                ]);

                if ($product->product_type === 'ton') {
                    foreach ($coils as $coil) {
                        $source = InventorySource::create([
                            'code' => 'TMP-'.Str::random(12),
                            'product_id' => $product->id,
                            'warehouse_id' => $receiving->warehouse_id,
                            'purchase_receiving_item_id' => $receivingItem->id,
                            'original_length' => $coil['original_length'],
                            'original_weight' => $coil['original_weight'],
                            'remaining_length' => $coil['original_length'],
                            'purchase_price_per_kg' => $itemData['actual_price'],
                        ]);
                        $source->update(['code' => 'C'.str_pad((string) $source->id, 6, '0', STR_PAD_LEFT)]);
                    }
                } elseif ($product->product_type === 'sat') {
                    foreach ($bundles as $bundle) {
                        $receivingItem->bundles()->create([
                            'bar_count' => $bundle['bar_count'],
                            'weight' => $bundle['weight'],
                        ]);
                    }
                }

                $this->increaseStock($product->id, $receiving->warehouse_id, $receivedQuantity, $receiving);

                if (in_array($product->product_type, ['sat', 'ton'], true)) {
                    $weight = $product->product_type === 'sat' ? $pricingQuantity : $receivedQuantity;
                    $quantity = $product->product_type === 'sat' ? $receivedQuantity : array_sum(array_column($coils, 'original_length'));
                    $weight = number_format($weight, 3, '.', '');
                    $quantity = number_format($quantity, 3, '.', '');
                    if (bccomp($weight, '0', 3) <= 0 || bccomp($quantity, '0', 3) <= 0) {
                        throw ValidationException::withMessages([
                            'items' => ['Tổng trọng lượng và số cây hoặc chiều dài phải lớn hơn 0.'],
                        ]);
                    }

                    $purchasePrice = bcdiv(bcmul($receivingItem->actual_price, $weight, 5), $quantity, 2);
                    $product->update([
                        'purchase_price' => $purchasePrice,
                        'selling_price' => bcmul($purchasePrice, '1.10', 2),
                    ]);
                } elseif ($product->product_type === 'standard') {
                    $product->update([
                        'purchase_price' => $itemData['actual_price'],
                        'selling_price' => bcmul((string) $itemData['actual_price'], '1.10', 2),
                    ]);
                }

                $totalAmount += $lineAmount;

                // overview/04-purchasing.md §16.2 — warn only, never block.
                $quantityColumn = $this->purchaseOrderQuantityColumn($poItem, $product);
                $alreadyReceived = (float) PurchaseReceivingItem::where('purchase_order_item_id', $poItem->id)->sum($quantityColumn);
                if (bccomp((string) $alreadyReceived, (string) $poItem->quantity, 3) !== 0) {
                    $warnings[] = "Sản phẩm {$product->name}: tổng đã nhận ({$alreadyReceived}) khác số lượng đặt ({$poItem->quantity}).";
                }
            }

            $receiving->update(['total_amount' => $totalAmount]);
            $this->refreshPurchaseOrderStatus($po);

            return [$receiving, $warnings];
        });

        return response()->json([
            ...$receiving->load([
                'purchaseOrder', 'supplier', 'warehouse',
                'items.product', 'items.unit', 'items.coils', 'items.bundles',
            ])->toArray(),
            'warnings' => $warnings,
        ], 201);
    }

    /**
     * @return array{0: float, 1: ?float, 2: float, 3: array, 4: array}
     */
    private function computeLine(Product $product, array $itemData): array
    {
        $actualPrice = (float) $itemData['actual_price'];

        if ($product->product_type === 'ton') {
            $coils = $itemData['coils'] ?? [];
            if (empty($coils)) {
                throw ValidationException::withMessages(['items' => ['Sản phẩm tôn phải khai chi tiết từng cuộn.']]);
            }
            $totalWeight = array_sum(array_column($coils, 'original_weight'));

            return [$totalWeight, null, $totalWeight * $actualPrice, $coils, []];
        }

        if ($product->product_type === 'sat') {
            $bundles = $itemData['bundles'] ?? [];
            if (empty($bundles)) {
                throw ValidationException::withMessages(['items' => ['Sản phẩm sắt phải khai chi tiết từng bó.']]);
            }
            $totalBarCount = array_sum(array_column($bundles, 'bar_count'));
            $totalWeight = array_sum(array_column($bundles, 'weight'));

            return [$totalBarCount, $totalWeight, $totalWeight * $actualPrice, [], $bundles];
        }

        if ($product->product_type === 'van') {
            $quantity = (float) ($itemData['received_quantity'] ?? 0);
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['items' => ['Ván phải nhập số tấm nhận.']]);
            }
            $volume = (float) $product->length * (float) $product->width * (float) $product->thickness * $quantity;

            return [$quantity, $volume, $volume * $actualPrice, [], []];
        }

        $quantity = (float) ($itemData['received_quantity'] ?? 0);
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['items' => ['Số lượng nhận phải lớn hơn 0.']]);
        }

        return [$quantity, null, $quantity * $actualPrice, [], []];
    }

    private function increaseStock(int $productId, int $warehouseId, float $quantity, PurchaseReceiving $receiving): void
    {
        $this->inventoryService->increase($productId, $warehouseId, $quantity, 'purchase_receiving', PurchaseReceiving::class, $receiving->id);
    }

    private function refreshPurchaseOrderStatus(PurchaseOrder $po): void
    {
        $po->load('items.product');
        $fullyReceived = true;
        $anyReceived = false;

        foreach ($po->items as $item) {
            $quantityColumn = $this->purchaseOrderQuantityColumn($item, $item->product);
            $received = (float) PurchaseReceivingItem::where('purchase_order_item_id', $item->id)->sum($quantityColumn);
            if ($received > 0) {
                $anyReceived = true;
            }
            if (bccomp((string) $received, (string) $item->quantity, 3) < 0) {
                $fullyReceived = false;
            }
        }

        $po->update(['status' => $fullyReceived ? 'received' : ($anyReceived ? 'partially_received' : 'ordered')]);
    }

    private function purchaseOrderQuantityColumn(PurchaseOrderItem $item, Product $product): string
    {
        if (
            in_array($product->product_type, ['sat', 'van'], true)
            && $product->purchase_unit_id === $item->unit_id
        ) {
            return 'pricing_quantity';
        }

        return 'received_quantity';
    }
}
