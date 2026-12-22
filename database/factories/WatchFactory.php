<?php

namespace Database\Factories;

use App\Models\Watch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Watch> */
class WatchFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Xe đẩy', 'keywords' => 'xe đẩy', 'is_active' => true];
    }
}
