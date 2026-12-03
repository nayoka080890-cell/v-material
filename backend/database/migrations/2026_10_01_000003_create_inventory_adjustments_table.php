<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            // Only set when adjusting one specific Tôn coil instead of the aggregate stock.
            $table->foreignId('inventory_source_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity_before', 18, 3);
            $table->decimal('quantity_change', 18, 3);
            $table->decimal('quantity_after', 18, 3);
            $table->text('reason');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustments');
    }
};
