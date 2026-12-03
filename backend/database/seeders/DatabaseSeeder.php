<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            WarehouseSeeder::class,
            TonProfileSeeder::class,
            ProductSeeder::class,
        ]);

        User::query()->firstOrCreate(
            ['email' => 'admin@vmaterial.test'],
            [
                'name' => 'Administrator',
                'password' => 'password',
                'role_id' => Role::query()->where('name', 'Administrator')->value('id'),
                'status' => 'active',
            ]
        );
    }
}
