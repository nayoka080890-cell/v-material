<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            // overview/10-payments-and-debt.md §43 — nhân viên chọn order để phân bổ, hoặc hệ thống tự phân
            // bổ phần còn lại theo thứ tự nợ cũ nhất trước (BR-017).
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->timestamps();

            // Một payment chỉ nên có 1 dòng phân bổ cho mỗi order (số tiền được cộng dồn vào dòng đó).
            $table->unique(['customer_payment_id', 'sales_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_allocations');
    }
};
