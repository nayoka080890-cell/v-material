<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InventoryAdjustment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissionNames): User
    {
        $role = Role::factory()->create();
        $role->permissions()->attach(
            collect($permissionNames)->map(fn (string $name) => Permission::factory()->create(['name' => $name])->id)
        );

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_guest_cannot_access_audit_log_report(): void
    {
        $response = $this->getJson('/api/reports/audit-log');

        $response->assertUnauthorized();
    }

    public function test_merges_audit_logs_and_inventory_adjustments_sorted_by_most_recent_first(): void
    {
        $admin = $this->userWithPermissions(['view-reports']);
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();

        AuditLog::create([
            'user_id' => $user->id,
            'auditable_type' => 'SalesOrder',
            'auditable_id' => 1,
            'reference_code' => 'SO-000001',
            'action' => 'cancelled',
            'old_values' => ['status' => 'pending'],
            'new_values' => ['status' => 'cancelled'],
            'reason' => 'Khách đổi ý',
            'created_at' => '2026-01-01 10:00:00',
        ]);

        $adjustment = InventoryAdjustment::create([
            'code' => 'ADJ-000001',
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_before' => 100,
            'quantity_change' => -2,
            'quantity_after' => 98,
            'reason' => 'Kiểm kê thực tế',
            'user_id' => $user->id,
        ]);
        $adjustment->created_at = '2026-01-02 10:00:00';
        $adjustment->save();

        $response = $this->actingAs($admin)->getJson('/api/reports/audit-log');

        $response->assertOk();
        $entries = $response->json();
        $this->assertCount(2, $entries);
        // Mới nhất trước (InventoryAdjustment ngày 02 > AuditLog ngày 01).
        $this->assertSame('ADJ-000001', $entries[0]['reference_code']);
        $this->assertSame('adjusted', $entries[0]['action']);
        $this->assertSame('98.000', (string) $entries[0]['new_values']['quantity']);
        $this->assertSame('SO-000001', $entries[1]['reference_code']);
        $this->assertSame('cancelled', $entries[1]['action']);
        $this->assertSame('Khách đổi ý', $entries[1]['reason']);
    }

    public function test_search_filters_by_reference_code_across_both_sources(): void
    {
        $admin = $this->userWithPermissions(['view-reports']);
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();

        AuditLog::create([
            'user_id' => $user->id, 'auditable_type' => 'SalesOrder', 'auditable_id' => 1,
            'reference_code' => 'SO-000001', 'action' => 'cancelled', 'created_at' => now(),
        ]);
        InventoryAdjustment::create([
            'code' => 'ADJ-000001', 'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'quantity_before' => 10, 'quantity_change' => 1, 'quantity_after' => 11,
            'reason' => 'x', 'user_id' => $user->id,
        ]);

        $response = $this->actingAs($admin)->getJson('/api/reports/audit-log?search=SO-');

        $response->assertOk();
        $entries = $response->json();
        $this->assertCount(1, $entries);
        $this->assertSame('SO-000001', $entries[0]['reference_code']);
    }
}
