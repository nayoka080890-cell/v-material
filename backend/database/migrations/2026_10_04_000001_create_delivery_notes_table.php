<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            // Denormalized from the Sales Order at creation time, same reasoning as purchase_receivings.supplier_id.
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Sales Order has no warehouse of its own (Task 14) — Delivery Note is where the actual warehouse is chosen.
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('delivered_date');
            // pending (chưa giảm tồn) -> confirmed (đã giảm tồn) hoặc cancelled (chỉ khi còn pending).
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_notes');
    }
};
