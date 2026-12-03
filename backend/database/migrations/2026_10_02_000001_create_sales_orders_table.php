<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            // BR-008: customer bắt buộc, không có anonymous order trong V1.
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // pending -> cancelled for now (Task 18 delivery flow will add partially_delivered/completed).
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_orders');
    }
};
