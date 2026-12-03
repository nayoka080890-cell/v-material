<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_note_item_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_item_id')->constrained()->cascadeOnDelete();
            // Task 17/18: tôn phải chọn cuộn cụ thể để giao — chỉ khi Delivery Note được xác nhận thì
            // remaining_length của cuộn này mới thực sự bị trừ (BR-009 source traceability).
            $table->foreignId('inventory_source_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_note_item_sources');
    }
};
