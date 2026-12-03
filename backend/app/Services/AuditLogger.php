<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

// Task 24 / overview §54: ghi lại WHO/WHAT/WHEN/BEFORE/AFTER/WHY cho các thay đổi quan trọng (sửa/hủy đơn...).
// InventoryAdjustment (Task 11) đã tự có đủ các trường này cho riêng nghiệp vụ điều chỉnh tồn kho — service
// này dùng cho các nghiệp vụ còn lại (Sales Order, Purchase Order, Delivery Note...), và ReportController sẽ
// gộp cả hai nguồn lại thành 1 audit log thống nhất.
class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        Model $auditable,
        string $referenceCode,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?int $userId = null
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $userId,
            'auditable_type' => class_basename($auditable),
            'auditable_id' => $auditable->getKey(),
            'reference_code' => $referenceCode,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
