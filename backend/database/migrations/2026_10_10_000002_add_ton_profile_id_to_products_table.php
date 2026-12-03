<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // tasks_addition/phase07/task_26.md — sản phẩm tôn sinh ra từ Gia công tôn được định danh theo
        // bộ (Product nguồn, length, ton_profile_id). Nullable vì chỉ áp dụng cho product_type = ton.
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('ton_profile_id')->nullable()->after('product_type')
                ->constrained('ton_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ton_profile_id');
        });
    }
};
