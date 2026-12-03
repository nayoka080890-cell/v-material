<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // tasks_addition/phase07/task_25.md — danh mục "loại sóng" (9 sóng, 11 sóng, sóng ngói...),
        // tách riêng khỏi tên Product để lọc/báo cáo dựa trên ID thật thay vì parse chuỗi tên.
        Schema::create('ton_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ton_profiles');
    }
};
