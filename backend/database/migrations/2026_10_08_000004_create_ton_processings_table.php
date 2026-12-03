<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ton_processings', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            // Cuộn nguyên liệu bị tiêu hao (ví dụ C001).
            $table->foreignId('source_inventory_source_id')->constrained('inventory_sources')->restrictOnDelete();
            // Sản phẩm đầu ra sau gia công (ví dụ Tôn 9 sóng) — phải khác sản phẩm nguồn.
            $table->foreignId('output_product_id')->constrained('products')->restrictOnDelete();
            // Source mới đại diện cho lượng hàng đã gia công, traceability qua inventory_sources.parent_source_id.
            $table->foreignId('output_inventory_source_id')->constrained('inventory_sources')->restrictOnDelete();
            $table->decimal('quantity_consumed', 18, 3);
            $table->decimal('quantity_produced', 18, 3);
            $table->date('processed_date');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ton_processings');
    }
};
