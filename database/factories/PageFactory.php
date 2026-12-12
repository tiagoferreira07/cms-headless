<?php

namespace Database\Factories;

use App\Models\Page;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pages are normally saved through App\Actions\SavePage, which validates blocks and builds the path.
 * The factory writes rows directly, for tests that need pages to exist.
 *
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->unique()->words(2, true));
        $slug = Str::slug($title);

        return [
            'site_id' => Site::factory(),
            'title' => $title,
            'slug' => $slug,
            'path' => '/'.$slug,
            'status' => 'draft',
            'blocks' => [
                ['id' => Str::lower(Str::random(10)), 'type' => 'text', 'data' => ['body' => '<p>'.fake()->sentence().'</p>'], 'hidden' => false],
            ],
            'seo' => [],
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => 'published', 'published_at' => now()->subMinute()]);
    }

    public function home(): static
    {
        return $this->state(fn () => ['title' => 'Início', 'slug' => '', 'path' => '/']);
    }

    /** A child of $parent, with the path built from the parent's. */
    public function childOf(Page $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'site_id' => $parent->site_id,
            'parent_id' => $parent->id,
            'path' => rtrim($parent->path, '/').'/'.$attributes['slug'],
        ]);
    }
}
