<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_returns', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            // BR-008 áp dụng tương tự: Return luôn gắn với 1 khách hàng cụ thể.
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Kho nhận lại hàng trả — nơi inventory source mới (BR-010) sẽ được tạo.
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_returns');
    }
};
