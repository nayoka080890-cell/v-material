<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Task 24 / overview §54: audit phải trả lời được WHO/WHAT/WHEN/BEFORE/AFTER/WHY cho các thay đổi
        // quan trọng (sửa/hủy đơn...). Lưu reference_code (vd "SO-000012") trực tiếp thay vì chỉ auditable_id
        // để hiển thị lịch sử mà không cần join ngược lại bảng gốc (đơn có thể đã bị hủy/đổi dữ liệu sau đó).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->string('reference_code');
            // created | updated | cancelled | confirmed.
            $table->string('action');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
