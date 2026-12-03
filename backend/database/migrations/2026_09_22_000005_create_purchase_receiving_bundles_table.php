<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receiving_bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receiving_item_id')->constrained()->cascadeOnDelete();
            // Sắt bundle detail: NOT its own Inventory Source — bar_count is aggregated straight into inventory_stocks.
            $table->decimal('bar_count', 18, 3);
            $table->decimal('weight', 18, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receiving_bundles');
    }
};
