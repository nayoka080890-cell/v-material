<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\InventorySource;
use App\Models\Product;
use App\Models\SalesOrder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Shared between DeliveryNoteController (manual creation from the Delivery Notes page) and
// SalesOrderController (delivery note auto-generated right after a sales order is created), so both
// paths enforce identical business rules (overview §40/§41, PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md).
class DeliveryNoteService
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function assertItemsAreValid(SalesOrder $salesOrder, array $items, int $warehouseId): void
    {
        foreach ($items as $itemData) {
            $soItem = $salesOrder->items->firstWhere('id', $itemData['sales_order_item_id']);
            if (! $soItem) {
                throw ValidationException::withMessages([
                    'items' => ['Dòng hàng không thuộc đơn bán hàng đã chọn.'],
                ]);
            }

            $product = Product::findOrFail($soItem->product_id);

            // overview §41: cho phép giao một phần, nhiều lần, nhưng tổng không được vượt số lượng đã đặt.
            $alreadyDelivered = DeliveryNoteItem::where('sales_order_item_id', $soItem->id)
                ->whereHas('deliveryNote', fn ($q) => $q->where('status', '!=', 'cancelled'))
                ->sum('quantity');
            $remaining = bcsub((string) $soItem->quantity, (string) $alreadyDelivered, 3);

            if (bccomp((string) $itemData['quantity'], $remaining, 3) > 0) {
                throw ValidationException::withMessages([
                    'items' => ["Số lượng giao sản phẩm \"{$product->name}\" vượt quá số lượng còn lại ({$remaining})."],
                ]);
            }

            // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md — Phiếu giao hàng luôn giao đúng cuộn đã chốt từ lúc
            // lập Sales Order (mỗi dòng SO tôn luôn đúng 1 nguồn), không còn chọn/gợi ý cuộn khác nữa,
            // kể cả khi cuộn đó không còn đủ hàng — nhân viên không có lựa chọn thay thế ở đây.
            if ($product->product_type === 'ton') {
                $committed = $soItem->sources->first();
                $source = $committed ? InventorySource::find($committed->inventory_source_id) : null;

                if (! $committed || ! $source) {
                    throw ValidationException::withMessages([
                        'items' => ["Dòng hàng \"{$product->name}\" trong đơn bán hàng chưa có nguồn (cuộn) đã chọn."],
                    ]);
                }

                if ($source->warehouse_id !== $warehouseId) {
                    throw ValidationException::withMessages([
                        'items' => ["Cuộn {$source->code} đã chọn khi lập đơn bán hàng không thuộc kho giao hàng đã chọn."],
                    ]);
                }

                if (bccomp((string) $itemData['quantity'], (string) $source->remaining_length, 3) > 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Cuộn {$source->code} không còn đủ ({$source->remaining_length}) để giao {$itemData['quantity']} cho sản phẩm \"{$product->name}\"."],
                    ]);
                }

                continue;
            }

            if (! empty($itemData['sources'] ?? [])) {
                throw ValidationException::withMessages([
                    'items' => ['Chỉ sản phẩm tôn mới được chọn nguồn (cuộn) cụ thể.'],
                ]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function create(SalesOrder $salesOrder, int $warehouseId, string $deliveredDate, ?string $notes, array $items): DeliveryNote
    {
        $dn = DeliveryNote::create([
            'code' => 'TMP-'.Str::random(12),
            'sales_order_id' => $salesOrder->id,
            'customer_id' => $salesOrder->customer_id,
            'warehouse_id' => $warehouseId,
            'delivered_date' => $deliveredDate,
            'notes' => $notes,
        ]);
        $dn->update(['code' => 'DN-'.str_pad((string) $dn->id, 6, '0', STR_PAD_LEFT)]);

        foreach ($items as $itemData) {
            $soItem = $salesOrder->items->firstWhere('id', $itemData['sales_order_item_id']);

            $dnItem = $dn->items()->create([
                'sales_order_item_id' => $soItem->id,
                'product_id' => $soItem->product_id,
                'unit_id' => $soItem->unit_id,
                'quantity' => $itemData['quantity'],
            ]);

            // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md — luôn dùng đúng cuộn đã chốt ở Sales Order (đã
            // kiểm tra tồn tại/đủ hàng/đúng kho ở assertItemsAreValid), bỏ qua mọi `sources` client gửi.
            $committed = $soItem->sources->first();
            if ($committed) {
                $dnItem->sources()->create([
                    'inventory_source_id' => $committed->inventory_source_id,
                    'quantity' => $itemData['quantity'],
                ]);
            }
        }

        return $dn;
    }
}
