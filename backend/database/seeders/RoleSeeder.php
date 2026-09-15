<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $administrator = Role::query()->firstOrCreate(
            ['name' => 'Administrator'],
            ['description' => 'Toàn quyền quản trị hệ thống']
        );

        $administrator->permissions()->sync(Permission::query()->pluck('id'));
    }
}
