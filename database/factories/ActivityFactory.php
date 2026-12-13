<?php

namespace Database\Factories;

use App\Models\ConservationArea;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ActivityFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->words(2, true));

        return [
            'conservation_area_id' => ConservationArea::factory(),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'duration_minutes' => 120,
            'price_malaysian' => 50,
            'price_non_malaysian' => 80,
            'price_unit' => 'person',
            'is_active' => true,
        ];
    }
}
