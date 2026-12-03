<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_sources', function (Blueprint $table) {
            // Set when this source was split off another source during a partial Warehouse Transfer (Task 12) — preserves traceability without reusing the parent's code.
            $table->foreignId('parent_source_id')->nullable()->after('purchase_receiving_item_id')
                ->constrained('inventory_sources')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_sources', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_source_id');
        });
    }
};
