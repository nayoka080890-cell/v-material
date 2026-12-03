<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            ['name' => 'manage-users', 'description' => 'Quản lý tài khoản người dùng'],
            ['name' => 'manage-roles', 'description' => 'Quản lý vai trò và phân quyền'],
            ['name' => 'manage-warehouses', 'description' => 'Quản lý kho hàng'],
            ['name' => 'manage-products', 'description' => 'Quản lý sản phẩm và danh mục'],
            ['name' => 'manage-units', 'description' => 'Quản lý đơn vị tính'],
            ['name' => 'manage-customers', 'description' => 'Quản lý khách hàng'],
            ['name' => 'manage-suppliers', 'description' => 'Quản lý nhà cung cấp'],
            ['name' => 'manage-purchase-orders', 'description' => 'Quản lý đơn đặt hàng mua'],
            ['name' => 'manage-purchase-receivings', 'description' => 'Quản lý phiếu nhập hàng'],
            ['name' => 'view-inventory', 'description' => 'Xem tồn kho'],
            ['name' => 'manage-warehouse-transfers', 'description' => 'Quản lý chuyển kho'],
            ['name' => 'manage-inventory-adjustments', 'description' => 'Quản lý điều chỉnh tồn kho'],
            ['name' => 'manage-sales-orders', 'description' => 'Quản lý đơn bán hàng'],
            ['name' => 'manage-delivery-notes', 'description' => 'Quản lý phiếu giao hàng'],
            ['name' => 'manage-customer-payments', 'description' => 'Quản lý thanh toán của khách hàng'],
            ['name' => 'manage-supplier-payments', 'description' => 'Quản lý thanh toán cho nhà cung cấp'],
            ['name' => 'manage-customer-returns', 'description' => 'Quản lý trả hàng của khách hàng'],
            ['name' => 'manage-ton-processing', 'description' => 'Quản lý gia công tôn'],
            ['name' => 'view-reports', 'description' => 'Xem báo cáo (doanh thu, tồn kho, audit log...)'],
        ];

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission['name']], $permission);
        }
    }
}
