<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receiving_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receiving_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            // Inventory-unit quantity: kg total (Tôn), cây total (Sắt), tấm (Ván), or the normal unit otherwise.
            $table->decimal('received_quantity', 18, 3);
            // Only set when the pricing unit differs from the inventory unit (Sắt: total kg weight, Ván: m³). Null = same as received_quantity.
            $table->decimal('pricing_quantity', 18, 3)->nullable();
            $table->decimal('actual_price', 18, 2);
            $table->decimal('line_amount', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receiving_items');
    }
};
