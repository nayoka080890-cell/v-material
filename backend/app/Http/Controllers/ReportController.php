<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DeliveryNoteItem;
use App\Models\InventoryAdjustment;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Task 24 — Audit + Reports + Final Review. Nhiều báo cáo trong overview §55 đã có endpoint riêng từ các task
// trước (tồn kho: /api/inventory/stocks + /api/inventory/sources, lịch sử nhập hàng: /api/purchase-receivings,
// công nợ khách/NCC: /api/customer-payments/summary + /api/supplier-payments/summary, giao hàng:
// /api/delivery-notes, trả hàng: /api/customer-returns). Controller này chỉ bổ sung các báo cáo còn thiếu:
// doanh thu/lợi nhuận gộp, nhập-xuất-chuyển-điều chỉnh tồn kho (gộp theo inventory_movements), và audit log.
class ReportController extends Controller
{
    // overview §55/§56: Revenue - Cost = Gross Profit. Cost = Purchase Cost (BR-001), không tính chi phí
    // vận hành/gia công (BR-023). Doanh thu được ghi nhận khi Delivery Note đã XÁC NHẬN (hàng thực sự xuất
    // kho — BR-005), không tính Sales Order còn pending/chưa giao, để khớp với thời điểm tồn kho thực sự giảm.
    public function revenue(Request $request): JsonResponse
    {
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $items = DeliveryNoteItem::query()
            ->with(['product', 'salesOrderItem', 'sources.inventorySource'])
            ->whereHas('deliveryNote', function ($q) use ($request) {
                $q->where('status', 'confirmed');
                if ($request->filled('date_from')) {
                    $q->whereDate('delivered_date', '>=', $request->string('date_from'));
                }
                if ($request->filled('date_to')) {
                    $q->whereDate('delivered_date', '<=', $request->string('date_to'));
                }
            })
            ->get();

        $totalRevenue = '0.00';
        $totalCost = '0.00';
        $byProduct = [];

        foreach ($items as $item) {
            [$lineRevenue, $lineCost] = $this->deliveryLineRevenueAndCost($item);

            $totalRevenue = bcadd($totalRevenue, $lineRevenue, 2);
            $totalCost = bcadd($totalCost, $lineCost, 2);

            $byProduct[$item->product_id] ??= [
                'product_id' => $item->product_id,
                'product_name' => $item->product->name,
                'quantity' => '0.000',
                'revenue' => '0.00',
                'cost' => '0.00',
            ];
            $byProduct[$item->product_id]['quantity'] = bcadd($byProduct[$item->product_id]['quantity'], (string) $item->quantity, 3);
            $byProduct[$item->product_id]['revenue'] = bcadd($byProduct[$item->product_id]['revenue'], $lineRevenue, 2);
            $byProduct[$item->product_id]['cost'] = bcadd($byProduct[$item->product_id]['cost'], $lineCost, 2);
        }

        $byProduct = array_map(function (array $row) {
            $row['gross_profit'] = bcsub($row['revenue'], $row['cost'], 2);

            return $row;
        }, $byProduct);

        return response()->json([
            'total_revenue' => $totalRevenue,
            'total_cost' => $totalCost,
            'gross_profit' => bcsub($totalRevenue, $totalCost, 2),
            'by_product' => array_values($byProduct),
        ]);
    }

    public function dashboardRevenue(Request $request): JsonResponse
    {
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $canViewCustomers = $request->user()->can('manage-customers');
        $items = DeliveryNoteItem::query()
            ->with(['product', 'salesOrderItem', $canViewCustomers ? 'deliveryNote.customer' : 'deliveryNote'])
            ->whereHas('deliveryNote', fn ($query) => $query
                ->where('status', 'confirmed')
                ->whereDate('delivered_date', '>=', $start)
                ->whereDate('delivered_date', '<=', $end))
            ->get();

        $total = '0.00';
        $daily = [];
        $customers = [];
        $products = [];
        foreach ($items as $item) {
            $amount = $this->deliveryLineRevenue($item);
            $date = $item->deliveryNote->delivered_date->format('Y-m-d');
            $total = bcadd($total, $amount, 2);
            $daily[$date] = bcadd($daily[$date] ?? '0.00', $amount, 2);
            if ($canViewCustomers) {
                $customer = $item->deliveryNote->customer;
                $customers[$customer->id] ??= ['id' => $customer->id, 'name' => $customer->name, 'revenue' => '0.00'];
                $customers[$customer->id]['revenue'] = bcadd($customers[$customer->id]['revenue'], $amount, 2);
            }
            $products[$item->product_id] ??= [
                'id' => $item->product_id, 'name' => $item->product->name,
                'sku' => $item->product->sku, 'revenue' => '0.00',
            ];
            $products[$item->product_id]['revenue'] = bcadd($products[$item->product_id]['revenue'], $amount, 2);
        }

        $rank = fn (array $rows) => collect(array_values($rows))
            ->sort(fn ($a, $b) => bccomp($b['revenue'], $a['revenue'], 2) ?: ($a['id'] <=> $b['id']))
            ->take(5)->values();

        return response()->json([
            'period_start' => $start,
            'period_end' => $end,
            'total_revenue' => $total,
            'daily' => (object) $daily,
            'customers' => $canViewCustomers ? $rank($customers) : null,
            'products' => $rank($products),
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function deliveryLineRevenueAndCost(DeliveryNoteItem $item): array
    {
        $lineRevenue = $this->deliveryLineRevenue($item);

        if ($item->product->product_type === 'ton') {
            // Tôn: giá vốn thực tế theo đúng (các) cuộn đã xuất cho dòng giao hàng này (BR-009 traceability).
            $lineCost = '0.00';
            foreach ($item->sources as $src) {
                $lineCost = bcadd($lineCost, bcmul((string) $src->quantity, (string) $src->inventorySource->purchase_price_per_kg, 2), 2);
            }
        } else {
            // Sản phẩm thường/sắt/ván: V1 không duy trì FIFO/weighted-average theo từng giao dịch (overview §74),
            // dùng giá vốn tham khảo (bình quân gia quyền từ các lần nhập, fallback về Product.purchase_price).
            $lineCost = bcmul((string) $item->quantity, $this->referenceCost($item->product_id), 2);
        }

        return [$lineRevenue, $lineCost];
    }

    private function deliveryLineRevenue(DeliveryNoteItem $item): string
    {
        $soItem = $item->salesOrderItem;
        $effectiveUnitPrice = bcdiv(
            bcsub(bcmul((string) $soItem->quantity, (string) $soItem->selling_price, 4), (string) $soItem->discount, 4),
            (string) $soItem->quantity,
            4
        );

        return bcmul($effectiveUnitPrice, (string) $item->quantity, 2);
    }

    private function referenceCost(int $productId): string
    {
        $row = DB::table('purchase_receiving_items')
            ->where('product_id', $productId)
            ->selectRaw('SUM(line_amount) as total_amount, SUM(received_quantity) as total_quantity')
            ->first();

        if ($row && (float) $row->total_quantity > 0) {
            return (string) round((float) $row->total_amount / (float) $row->total_quantity, 2);
        }

        return (string) Product::find($productId)?->purchase_price;
    }

    // overview §55: Inventory -> Nhập/Xuất/Chuyển/Điều chỉnh — inventory_movements đã ghi lại toàn bộ các
    // giao dịch làm thay đổi tồn kho (dấu +/- trong "quantity" thể hiện nhập/xuất), chỉ cần lọc + liệt kê.
    public function inventoryMovements(Request $request): JsonResponse
    {
        $query = InventoryMovement::query()->with(['product', 'warehouse']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest()->get());
    }

    // Task 24 / overview §54: audit log hợp nhất — gộp AuditLog (sửa/hủy/xác nhận đơn hàng) với
    // InventoryAdjustment (Task 11 đã tự có đủ before/after/reason/user/time cho riêng điều chỉnh tồn kho),
    // để nhân viên xem được toàn bộ lịch sử thay đổi quan trọng ở một nơi duy nhất.
    public function auditLog(Request $request): JsonResponse
    {
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'search' => ['nullable', 'string'],
        ]);

        $logQuery = AuditLog::query()->with('user');
        $adjustmentQuery = InventoryAdjustment::query()->with(['user', 'product']);

        if ($request->filled('date_from')) {
            $logQuery->whereDate('created_at', '>=', $request->string('date_from'));
            $adjustmentQuery->whereDate('created_at', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $logQuery->whereDate('created_at', '<=', $request->string('date_to'));
            $adjustmentQuery->whereDate('created_at', '<=', $request->string('date_to'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $logQuery->where('reference_code', 'like', "%{$search}%");
            $adjustmentQuery->where('code', 'like', "%{$search}%");
        }

        $entries = $logQuery->get()->map(fn (AuditLog $log) => [
            'id' => 'log-'.$log->id,
            'reference_code' => $log->reference_code,
            'auditable_type' => $log->auditable_type,
            'action' => $log->action,
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
            'reason' => $log->reason,
            'user' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
            'created_at' => $log->created_at?->toJSON(),
        ]);

        $adjustments = $adjustmentQuery->get()->map(fn (InventoryAdjustment $adj) => [
            'id' => 'adj-'.$adj->id,
            'reference_code' => $adj->code,
            'auditable_type' => 'InventoryAdjustment',
            'action' => 'adjusted',
            'old_values' => ['quantity' => (string) $adj->quantity_before],
            'new_values' => ['quantity' => (string) $adj->quantity_after],
            'reason' => $adj->reason,
            'user' => $adj->user ? ['id' => $adj->user->id, 'name' => $adj->user->name] : null,
            'created_at' => $adj->created_at?->toJSON(),
        ]);

        $merged = $entries->concat($adjustments)
            ->sortByDesc('created_at')
            ->values();

        return response()->json($merged);
    }
}
