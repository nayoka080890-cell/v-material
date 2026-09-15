<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Warehouse::query()->firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => 'Kho chính', 'status' => 'active']
        );
    }
}
