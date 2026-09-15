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
        ];

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission['name']], $permission);
        }
    }
}
