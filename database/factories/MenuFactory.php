<?php

namespace Database\Factories;

use App\Models\Menu;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['site_id' => Site::factory(), 'handle' => fake()->unique()->slug(1), 'name' => fake()->words(2, true)];
    }
}
