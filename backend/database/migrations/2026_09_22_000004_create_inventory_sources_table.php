<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_sources', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_receiving_item_id')->constrained()->restrictOnDelete();
            $table->decimal('original_length', 18, 3);
            $table->decimal('original_weight', 18, 3);
            $table->decimal('remaining_length', 18, 3);
            $table->decimal('purchase_price_per_kg', 18, 2);
            // active | depleted (remaining_length reaches 0) — sale allocation (Task 17) will update this.
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_sources');
    }
};
