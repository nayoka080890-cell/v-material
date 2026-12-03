<?php

namespace Tests\Feature;

use App\Models\InventorySource;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\TonProcessing;
use App\Models\TonProfile;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TonProcessingManagementTest extends TestCase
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

    private function makeSource(array $overrides = []): array
    {
        $warehouse = Warehouse::factory()->create();
        $sourceProduct = Product::factory()->create(['product_type' => 'ton']);
        $source = InventorySource::factory()->create(array_merge([
            'code' => 'C001',
            'product_id' => $sourceProduct->id,
            'warehouse_id' => $warehouse->id,
            'original_length' => 100,
            'original_weight' => 500,
            'remaining_length' => 100,
            'purchase_price_per_kg' => 20000,
        ], $overrides));

        return [$sourceProduct, $source];
    }

    public function test_guest_cannot_access_ton_processings(): void
    {
        $response = $this->getJson('/api/ton-processings');

        $response->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_processing(): void
    {
        $user = User::factory()->create();
        $tonProfile = TonProfile::factory()->create();
        [, $source] = $this->makeSource();

        $response = $this->actingAs($user)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ]);

        $response->assertForbidden();
    }

    public function test_processing_consumes_source_and_produces_a_new_traceable_output_source(): void
    {
        // tasks_addition/phase07/task_26.md: chọn nguồn + 4m x 4 tấm + loại sóng -> tự tạo Product mới.
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create(['name' => '11 sóng']);
        [$sourceProduct, $source] = $this->makeSource();

        $response = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'PRO-'));
        // Tổng mét = 4m x 4 tấm = 16m, tiêu hao = tạo ra (không hao hụt).
        $this->assertSame('16.000', $response->json('quantity_consumed'));
        $this->assertSame('16.000', $response->json('quantity_produced'));

        // Cuộn nguồn còn lại 84m.
        $this->assertSame('84.000', $source->fresh()->remaining_length);

        $outputProductId = $response->json('output_product_id');
        $outputProduct = Product::find($outputProductId);
        $this->assertSame($sourceProduct->id, $outputProduct->based_on_product_id);
        $this->assertSame($tonProfile->id, $outputProduct->ton_profile_id);
        $this->assertSame('4.000', $outputProduct->length);
        $this->assertSame("{$sourceProduct->name} - 4.000m - 11 sóng", $outputProduct->name);

        $outputSourceId = $response->json('output_inventory_source_id');
        $outputSource = InventorySource::find($outputSourceId);
        $this->assertSame($outputProduct->id, $outputSource->product_id);
        $this->assertSame($source->id, $outputSource->parent_source_id);
        $this->assertSame('16.000', $outputSource->remaining_length);
        // Giá vốn kế thừa từ nguồn (overview §31) — không cộng chi phí gia công.
        $this->assertSame('20000.00', $outputSource->purchase_price_per_kg);
        // Khối lượng bảo toàn theo tỷ lệ: 16/100 * 500 = 80.
        $this->assertSame('80.000', $outputSource->original_weight);
        $this->assertTrue(str_starts_with($outputSource->code, 'PRC'));
    }

    public function test_second_cut_with_same_selection_reuses_the_same_output_product(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create(['name' => '11 sóng']);
        [, $source] = $this->makeSource(['remaining_length' => 100]);

        $first = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ])->assertCreated();

        // Lần 2: cùng (Product nguồn, Độ dài, Loại sóng) nhưng khác số tấm -> vẫn ra đúng Product cũ.
        $second = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 2,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-11',
        ])->assertCreated();

        $this->assertSame($first->json('output_product_id'), $second->json('output_product_id'));
        $this->assertSame(1, Product::where('based_on_product_id', $source->product_id)->count());

        // Tồn kho của Product đầu ra cộng dồn: 16m (lần 1) + 8m (lần 2) = 24m.
        $outputProductId = $first->json('output_product_id');
        $this->assertSame(
            2,
            InventorySource::where('product_id', $outputProductId)->count()
        );
    }

    public function test_different_length_creates_a_different_output_product(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create(['name' => '11 sóng']);
        [, $source] = $this->makeSource(['remaining_length' => 100]);

        $first = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ])->assertCreated();

        $second = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 3,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-11',
        ])->assertCreated();

        $this->assertNotSame($first->json('output_product_id'), $second->json('output_product_id'));
    }

    public function test_cannot_consume_more_than_the_sources_remaining_length(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create();
        [, $source] = $this->makeSource(['remaining_length' => 10]);

        $response = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('sheet_count');
        $this->assertSame('10.000', $source->fresh()->remaining_length);
    }

    public function test_source_must_be_a_ton_product(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $standardProduct = Product::factory()->create(['product_type' => 'standard']);
        $source = InventorySource::factory()->create([
            'product_id' => $standardProduct->id, 'warehouse_id' => $warehouse->id, 'remaining_length' => 100,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 2,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('source_inventory_source_id');
    }

    public function test_user_with_permission_can_list_and_filter_processings(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $outputProductA = Product::factory()->create(['product_type' => 'ton']);
        TonProcessing::factory()->create(['output_product_id' => $outputProductA->id]);
        TonProcessing::factory()->create();

        $this->actingAs($admin)->getJson('/api/ton-processings')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)
            ->getJson("/api/ton-processings?output_product_id={$outputProductA->id}")
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_cancel_restores_source_and_invalidates_output(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create();
        [, $source] = $this->makeSource(['remaining_length' => 100]);

        $created = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ])->assertCreated();

        $processingId = $created->json('id');
        $outputSourceId = $created->json('output_inventory_source_id');

        $response = $this->actingAs($admin)
            ->postJson("/api/ton-processings/{$processingId}/cancel", ['reason' => 'Cắt sai thông số']);

        $response->assertOk();
        $response->assertJsonPath('status', 'cancelled');

        // Cuộn nguồn được hoàn trả đúng 16m -> về lại 100m.
        $this->assertSame('100.000', $source->fresh()->remaining_length);

        $outputSource = InventorySource::find($outputSourceId);
        $this->assertSame('0.000', $outputSource->remaining_length);
        $this->assertSame('cancelled', $outputSource->status);
    }

    public function test_cannot_cancel_a_processing_already_cancelled(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create();
        [, $source] = $this->makeSource(['remaining_length' => 100]);

        $created = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ])->assertCreated();

        $processingId = $created->json('id');
        $this->actingAs($admin)->postJson("/api/ton-processings/{$processingId}/cancel")->assertOk();

        $response = $this->actingAs($admin)->postJson("/api/ton-processings/{$processingId}/cancel");

        $response->assertUnprocessable();
    }

    public function test_cannot_cancel_when_output_source_already_partially_consumed(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create();
        [, $source] = $this->makeSource(['remaining_length' => 100]);

        $created = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ])->assertCreated();

        $outputSource = InventorySource::find($created->json('output_inventory_source_id'));
        $outputSource->update(['remaining_length' => 10]); // giả lập đã giao 1 phần

        $response = $this->actingAs($admin)->postJson("/api/ton-processings/{$created->json('id')}/cancel");

        $response->assertUnprocessable();
    }

    public function test_update_cancels_old_and_creates_a_new_processing(): void
    {
        $admin = $this->userWithPermissions(['manage-ton-processing']);
        $tonProfile = TonProfile::factory()->create();
        $newProfile = TonProfile::factory()->create();
        [, $source] = $this->makeSource(['remaining_length' => 100]);

        $created = $this->actingAs($admin)->postJson('/api/ton-processings', [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => $tonProfile->id,
            'processed_date' => '2026-10-10',
        ])->assertCreated();

        $response = $this->actingAs($admin)->patchJson("/api/ton-processings/{$created->json('id')}", [
            'source_inventory_source_id' => $source->id,
            'length_per_sheet' => 5,
            'sheet_count' => 2,
            'ton_profile_id' => $newProfile->id,
            'processed_date' => '2026-10-10',
            'reason' => 'Đổi độ dài cắt',
        ]);

        $response->assertOk();
        $this->assertNotSame($created->json('id'), $response->json('id'));
        $this->assertSame('cancelled', TonProcessing::find($created->json('id'))->status);
        $this->assertSame('10.000', $response->json('quantity_produced'));

        // Cuộn nguồn: 100 - 10 (lần sửa) = 90 (16m của lần cũ đã được hoàn trả trước khi trừ lại 10m mới).
        $this->assertSame('90.000', $source->fresh()->remaining_length);
    }
}
