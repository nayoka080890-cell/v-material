<?php

namespace App\Services;

use App\Models\InventorySource;
use App\Models\Product;
use Illuminate\Support\Collection;

// Task 17 / overview/06-special-product-groups.md §24 — tôn source allocation, dùng chung cho gợi ý nguồn
// lúc tạo Sales Order và lúc tạo Delivery Note (Task 18, có thêm điều kiện lọc theo kho giao hàng).
// Nguyên tắc: ưu tiên 1 source đủ đáp ứng (nhỏ nhất trong số các source đủ); nếu không có source nào đủ một
// mình thì kết hợp nhiều source, ưu tiên cuộn lớn trước để giảm số cuộn phải cắt. Đây chỉ là gợi ý — nhân
// viên có toàn quyền thay đổi (danh sách "candidates" trả về mọi cuộn còn hàng để tự chọn).
class TonSourceAllocationService
{
    /**
     * @return array{allocations: array<int, array<string, mixed>>, candidates: array<int, array<string, mixed>>, shortage: string}
     */
    public function suggest(Product $product, string $quantity, ?int $warehouseId = null): array
    {
        $needed = bcadd($quantity, '0', 3);

        $query = InventorySource::query()
            ->where('product_id', $product->id)
            ->where('remaining_length', '>', 0);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        $sources = $query->orderBy('remaining_length')->get();

        $exactFit = $sources->first(
            fn (InventorySource $source) => bccomp((string) $source->remaining_length, $needed, 3) >= 0
        );

        $allocations = [];
        $remaining = $needed;

        if ($exactFit) {
            $allocations[] = $this->allocationRow($exactFit, $needed);
            $remaining = '0.000';
        } else {
            // Không source nào đủ một mình -> ghép nhiều cuộn, lấy cuộn lớn nhất trước để dùng ít cuộn nhất có thể.
            foreach ($sources->sortByDesc('remaining_length') as $source) {
                if (bccomp($remaining, '0', 3) <= 0) {
                    break;
                }

                $take = bccomp((string) $source->remaining_length, $remaining, 3) >= 0
                    ? $remaining
                    : (string) $source->remaining_length;

                $allocations[] = $this->allocationRow($source, $take);
                $remaining = bcsub($remaining, $take, 3);
            }
        }

        return [
            'allocations' => $allocations,
            'candidates' => $this->candidateRows($sources),
            'shortage' => bccomp($remaining, '0', 3) > 0 ? $remaining : '0.000',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function candidateRows(Collection $sources): array
    {
        return $sources->map(fn (InventorySource $source) => [
            'inventory_source_id' => $source->id,
            'code' => $source->code,
            'warehouse_id' => $source->warehouse_id,
            'remaining_length' => (string) $source->remaining_length,
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function allocationRow(InventorySource $source, string $quantity): array
    {
        return [
            'inventory_source_id' => $source->id,
            'code' => $source->code,
            'warehouse_id' => $source->warehouse_id,
            'remaining_length' => (string) $source->remaining_length,
            'allocated_quantity' => $quantity,
        ];
    }
}
