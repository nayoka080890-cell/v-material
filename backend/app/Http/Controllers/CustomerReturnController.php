<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerReturn\StoreCustomerReturnRequest;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\InventorySource;
use App\Models\Product;
use App\Models\SalesOrderItem;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerReturnController extends Controller
{
    private const WITH = [
        'customer', 'warehouse',
        'items.product', 'items.unit', 'items.salesOrderItem', 'items.originalInventorySource',
    ];

    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = CustomerReturn::query()->with(['customer', 'warehouse', 'items'])->withCount('items');

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('return_date', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('return_date', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest('return_date')->latest('id')->get());
    }

    public function show(CustomerReturn $customerReturn): JsonResponse
    {
        return response()->json($customerReturn->load(self::WITH));
    }

    // overview §47/§48: Customer -> Return -> Inventory IN -> Debt/Money Adjustment. Không có bước "xác nhận"
    // riêng (khác Delivery Note) — giống Purchase Receiving, tạo Return là ghi nhận thực tế hàng đã về kho,
    // nên tăng tồn kho ngay lập tức.
    public function store(StoreCustomerReturnRequest $request): JsonResponse
    {
        $customerId = (int) $request->validated('customer_id');
        $warehouseId = (int) $request->validated('warehouse_id');
        $items = $request->validated('items');

        $this->assertItemsAreValid($customerId, $items);

        $return = DB::transaction(function () use ($request, $customerId, $warehouseId, $items) {
            // Code depends on the auto-increment id, so create with a temporary unique
            // placeholder first, then set the final formatted code.
            $return = CustomerReturn::create([
                'code' => 'TMP-'.Str::random(12),
                'customer_id' => $customerId,
                'warehouse_id' => $warehouseId,
                'return_date' => $request->validated('return_date'),
                'notes' => $request->validated('notes'),
            ]);
            $return->update(['code' => 'CR-'.str_pad((string) $return->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($items as $itemData) {
                $product = Product::findOrFail($itemData['product_id']);
                $quantity = (float) $itemData['quantity'];

                $returnItem = $return->items()->create([
                    'sales_order_item_id' => $itemData['sales_order_item_id'] ?? null,
                    'product_id' => $product->id,
                    'unit_id' => $itemData['unit_id'],
                    'quantity' => $quantity,
                    'unit_price' => $itemData['unit_price'],
                    'original_inventory_source_id' => $itemData['original_inventory_source_id'] ?? null,
                ]);

                // BR-010: hàng trả lại luôn tạo 1 inventory source MỚI (dù sản phẩm tôn hay không có traceability
                // theo cuộn), không bắt buộc và không tái sử dụng source ban đầu.
                if ($product->product_type === 'ton') {
                    $this->createReturnedCoil($returnItem, $product, $warehouseId, $quantity);
                } else {
                    $this->inventoryService->increase(
                        $product->id, $warehouseId, $quantity,
                        'customer_return', CustomerReturn::class, $return->id
                    );
                }
            }

            return $return;
        });

        return response()->json($return->load(self::WITH), 201);
    }

    private function createReturnedCoil(CustomerReturnItem $returnItem, Product $product, int $warehouseId, float $quantity): void
    {
        $original = $returnItem->original_inventory_source_id
            ? InventorySource::find($returnItem->original_inventory_source_id)
            : null;

        // overview §23: ước tính trọng lượng theo tỷ lệ chiều dài so với cuộn gốc (nếu có tham chiếu).
        // Đây chỉ là estimated weight, không phải actual scale weight.
        $estimatedWeight = $original && (float) $original->original_length > 0
            ? round(($quantity / (float) $original->original_length) * (float) $original->original_weight, 3)
            : 0;

        $pricePerKg = $original ? $original->purchase_price_per_kg : $product->purchase_price;

        $source = InventorySource::create([
            'code' => 'TMP-'.Str::random(12),
            'product_id' => $product->id,
            'warehouse_id' => $warehouseId,
            'purchase_receiving_item_id' => null,
            'parent_source_id' => $original?->id,
            'original_length' => $quantity,
            'original_weight' => $estimatedWeight,
            'remaining_length' => $quantity,
            'purchase_price_per_kg' => $pricePerKg,
        ]);
        // overview §48: mã nguồn mới (vd RETURN-XXXX), không tái sử dụng mã cuộn gốc.
        $source->update(['code' => 'RT'.str_pad((string) $source->id, 6, '0', STR_PAD_LEFT)]);

        $this->inventoryService->increase(
            $product->id, $warehouseId, $quantity,
            'customer_return', CustomerReturn::class, $returnItem->customer_return_id
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function assertItemsAreValid(int $customerId, array $items): void
    {
        foreach ($items as $itemData) {
            $product = Product::findOrFail($itemData['product_id']);

            if (! empty($itemData['sales_order_item_id'])) {
                $soItem = SalesOrderItem::with('salesOrder')->find($itemData['sales_order_item_id']);
                if (! $soItem || $soItem->salesOrder->customer_id !== $customerId) {
                    throw ValidationException::withMessages([
                        'items' => ['Dòng Sales Order tham chiếu không thuộc khách hàng này.'],
                    ]);
                }
            }

            if (! empty($itemData['original_inventory_source_id'])) {
                if ($product->product_type !== 'ton') {
                    throw ValidationException::withMessages([
                        'items' => ['Chỉ sản phẩm tôn mới được tham chiếu nguồn gốc (cuộn).'],
                    ]);
                }

                $source = InventorySource::find($itemData['original_inventory_source_id']);
                if (! $source || $source->product_id !== $product->id) {
                    throw ValidationException::withMessages([
                        'items' => ["Nguồn tham chiếu không thuộc sản phẩm \"{$product->name}\"."],
                    ]);
                }
            }
        }
    }
}
