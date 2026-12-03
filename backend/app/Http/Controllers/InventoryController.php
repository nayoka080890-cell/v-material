<?php

namespace App\Http\Controllers;

use App\Models\InventorySource;
use App\Models\InventoryStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    // overview/05-inventory.md §20.1 — kiểm tra tồn kho phải hiển thị cả giá nhập lẫn giá bán hiện tại.
    // Tôn is excluded here: its inventory unit is the coil/Source (meters), not a flat kg scalar — see sources() below.
    public function stocks(Request $request): JsonResponse
    {
        $query = InventoryStock::query()
            ->with(['product.category', 'product.unit', 'product.saleUnit', 'warehouse'])
            ->whereHas('product', fn ($q) => $q->where('product_type', '!=', 'ton'));

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('product_type')) {
            $productType = $request->string('product_type');
            $query->whereHas('product', fn ($q) => $q->where('product_type', $productType));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->whereHas('product', fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%"));
        }

        $stocks = $query->orderBy('product_id')->get();

        // Giá nhập tham khảo = giá vốn bình quân gia quyền (tổng tiền / tổng số lượng) từ các lần nhận hàng.
        $costs = DB::table('purchase_receiving_items')
            ->join('purchase_receivings', 'purchase_receivings.id', '=', 'purchase_receiving_items.purchase_receiving_id')
            ->selectRaw('purchase_receiving_items.product_id, purchase_receivings.warehouse_id, SUM(purchase_receiving_items.line_amount) as total_amount, SUM(purchase_receiving_items.received_quantity) as total_quantity')
            ->groupBy('purchase_receiving_items.product_id', 'purchase_receivings.warehouse_id')
            ->get()
            ->keyBy(fn ($row) => "{$row->product_id}-{$row->warehouse_id}");

        $stocks->each(function (InventoryStock $stock) use ($costs) {
            $cost = $costs->get("{$stock->product_id}-{$stock->warehouse_id}");
            $stock->reference_cost = $cost && (float) $cost->total_quantity > 0
                ? round((float) $cost->total_amount / (float) $cost->total_quantity, 2)
                : (float) $stock->product->purchase_price;
        });

        return response()->json($stocks);
    }

    // Tôn: mỗi cuộn còn tồn phải xem được riêng (overview/06-special-product-groups.md §22.2).
    public function sources(Request $request): JsonResponse
    {
        $query = InventorySource::query()->with(['product', 'warehouse'])->where('remaining_length', '>', 0);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        return response()->json($query->orderBy('code')->get());
    }
}
