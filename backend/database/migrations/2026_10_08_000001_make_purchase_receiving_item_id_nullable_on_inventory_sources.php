<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Task 22: hàng khách trả lại tạo một inventory source mới (BR-010), nhưng không có purchase_receiving_item
        // gốc (hàng không đến từ một lần nhận hàng nào) — cột này phải cho phép null.
        Schema::table('inventory_sources', function (Blueprint $table) {
            $table->foreignId('purchase_receiving_item_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_sources', function (Blueprint $table) {
            $table->foreignId('purchase_receiving_item_id')->nullable(false)->change();
        });
    }
};
