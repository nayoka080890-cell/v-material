<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_return_id')->constrained()->cascadeOnDelete();
            // Tùy chọn — không bắt buộc phải truy ngược về 1 dòng Sales Order cụ thể, nhưng nếu có thì dùng để
            // tham khảo giá bán gốc và truy vết nguồn gốc giao dịch.
            $table->foreignId('sales_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 3);
            // Giá trị dùng để tính tiền/công nợ điều chỉnh cho dòng này (overview §49).
            $table->decimal('unit_price', 18, 2);
            // Task 17/22 (BR-010): chỉ áp dụng cho sản phẩm tôn — nếu biết hàng trả lại vốn từ cuộn nào thì
            // có thể tham chiếu để kế thừa giá vốn/kg, nhưng KHÔNG bắt buộc phải quay lại đúng cuộn gốc.
            $table->foreignId('original_inventory_source_id')->nullable()->constrained('inventory_sources')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_return_items');
    }
};
