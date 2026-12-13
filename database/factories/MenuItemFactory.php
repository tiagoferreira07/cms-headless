<?php

namespace Database\Factories;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'menu_id' => Menu::factory(),
            'label' => fake()->word(),
            'type' => 'url',
            'url' => fake()->url(),
            'sort_order' => 0,
        ];
    }

    public function toPage(Page $page): static
    {
        return $this->state(fn () => ['type' => 'page', 'page_id' => $page->id, 'url' => null, 'label' => $page->title]);
    }
}
