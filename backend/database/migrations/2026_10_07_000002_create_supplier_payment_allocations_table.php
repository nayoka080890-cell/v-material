<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            // overview/10-payments-and-debt.md §45.1 — thanh toán có thể là đặt cọc theo Purchase Order
            // (chưa nhận hàng) hoặc thanh toán theo Purchase Receiving (đã nhận hàng). Đúng 1 trong 2 cột
            // dưới đây được set cho mỗi dòng (kiểm tra ở tầng ứng dụng, SQLite không hỗ trợ CHECK linh hoạt).
            $table->foreignId('purchase_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('purchase_receiving_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
    }
};
