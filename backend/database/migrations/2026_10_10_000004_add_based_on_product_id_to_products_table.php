<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // tasks_addition/phase07/task_26.md — định danh "sản phẩm đầu ra giống nhau" theo đúng bộ
        // (Product nguồn, length, ton_profile_id). Cần 1 FK tường minh tới Product nguồn thay vì suy
        // luận qua parse tên, để tìm-hoặc-tạo chính xác và ổn định.
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('based_on_product_id')->nullable()->after('ton_profile_id')
                ->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('based_on_product_id');
        });
    }
};
