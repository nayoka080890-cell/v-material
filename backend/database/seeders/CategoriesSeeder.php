<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Tôn Hoa Sen',
            'Tôn Hòa Phát',
            'Tôn Đông Á',
            'Sắt hộp Nam Hưng',
        ];

        foreach ($categories as $name) {
            Category::query()->firstOrCreate(
                ['name' => $name],
                ['status' => 'active']
            );
        }
    }
}