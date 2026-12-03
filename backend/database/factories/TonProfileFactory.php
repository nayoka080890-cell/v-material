<?php

namespace Database\Factories;

use App\Models\TonProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TonProfile>
 */
class TonProfileFactory extends Factory
{
    protected $model = TonProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Profile '.$this->faker->unique()->numerify('####'),
            'status' => 'active',
        ];
    }
}
