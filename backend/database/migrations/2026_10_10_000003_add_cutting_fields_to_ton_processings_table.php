<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // tasks_addition/phase07/task_26.md & task_27.md — nhập liệu mới (độ dài/tấm x số tấm + loại
        // sóng) và trạng thái Hủy/Sửa (status/cancelled_at/cancel_reason) cho 1 lần gia công.
        Schema::table('ton_processings', function (Blueprint $table) {
            $table->decimal('length_per_sheet', 18, 3)->nullable()->after('output_inventory_source_id');
            $table->unsignedInteger('sheet_count')->nullable()->after('length_per_sheet');
            $table->foreignId('ton_profile_id')->nullable()->after('sheet_count')
                ->constrained('ton_profiles')->nullOnDelete();
            $table->string('status')->default('active')->after('notes');
            $table->timestamp('cancelled_at')->nullable()->after('status');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('ton_processings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ton_profile_id');
            $table->dropColumn(['length_per_sheet', 'sheet_count', 'status', 'cancelled_at', 'cancel_reason']);
        });
    }
};
