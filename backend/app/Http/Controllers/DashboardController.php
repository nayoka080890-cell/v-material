<?php

namespace App\Http\Controllers;

use App\Models\CustomerPayment;
use App\Models\CustomerReturn;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use App\Models\SalesOrder;
use App\Models\SupplierPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function sales(): JsonResponse
    {
        return response()->json([
            'count' => SalesOrder::query()
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
        ]);
    }

    public function purchases(): JsonResponse
    {
        return response()->json([
            'count' => PurchaseOrder::query()
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            'orders' => PurchaseOrder::query()
                ->with('supplier:id,name')
                ->whereIn('status', ['ordered', 'partially_received'])
                ->latest()->limit(5)->get(['id', 'code', 'supplier_id', 'status', 'expected_delivery_date']),
        ]);
    }

    public function inventory(): JsonResponse
    {
        $stocks = DB::table('inventory_stocks')->selectRaw('product_id, SUM(quantity) as quantity')->groupBy('product_id');
        $coils = DB::table('inventory_sources')->where('remaining_length', '>', 0)
            ->selectRaw('product_id, SUM(remaining_length) as quantity')->groupBy('product_id');
        $quantity = "CASE WHEN products.product_type = 'ton' THEN COALESCE(coils.quantity, 0) ELSE COALESCE(stocks.quantity, 0) END";

        $products = Product::query()
            ->leftJoinSub($stocks, 'stocks', 'stocks.product_id', '=', 'products.id')
            ->leftJoinSub($coils, 'coils', 'coils.product_id', '=', 'products.id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->where('products.status', 'active')
            ->whereRaw("($quantity) <= 0")
            ->orderBy('products.name')
            ->limit(5)
            ->select(['products.id', 'products.name', 'products.sku', 'products.product_type', 'units.symbol'])
            ->selectRaw("$quantity as available_quantity")
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->product_type === 'ton' ? 'm' : $product->symbol,
                'quantity' => $product->available_quantity,
            ]);

        return response()->json($products);
    }

    public function receivables(): JsonResponse
    {
        $total = '0.00';
        SalesOrder::query()->where('status', '!=', 'cancelled')->with('items')
            ->chunkById(200, function ($orders) use (&$total) {
                foreach ($orders as $order) {
                    $total = bcadd($total, $order->totalAmount(), 2);
                }
            });
        CustomerReturn::query()->with('items')->chunkById(200, function ($returns) use (&$total) {
            foreach ($returns as $return) {
                $total = bcsub($total, $return->total_amount, 2);
            }
        });
        $total = bcsub($total, (string) CustomerPayment::sum('amount'), 2);

        return response()->json(['total' => $total]);
    }

    public function payables(): JsonResponse
    {
        $total = bcsub((string) PurchaseReceiving::sum('total_amount'), (string) PurchaseReceiving::sum('prepaid_amount'), 2);
        $total = bcsub($total, (string) SupplierPayment::sum('amount'), 2);

        return response()->json(['total' => $total]);
    }
}
