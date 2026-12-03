<?php

namespace Database\Seeders;

use App\Models\TonProfile;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

// tasks_addition/phase07/task_25.md — seed sẵn "11 sóng" làm giá trị mặc định khi mở form Gia công tôn.
class TonProfileSeeder extends Seeder
{
    public function run(): void
    {
        $profiles = ['11 sóng', '9 sóng', 'Sóng ngói'];

        foreach ($profiles as $name) {
            TonProfile::query()->firstOrCreate(['name' => $name]);
        }
    }
}
