<?php

namespace Database\Seeders;

use App\Actions\SaveEntry;
use App\Models\ApiKey;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Database\Seeder;

/**
 * Demo data for local development only:
 * a super admin, a "Demo" site with a "Projects" collection, and a read API key.
 */
class DatabaseSeeder extends Seeder
{
    public function run(SaveEntry $save): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Skipped: demo data is not seeded in production. Use "php artisan cms:admin" instead.');

            return;
        }

        $admin = User::factory()->create(['name' => 'Admin', 'email' => 'admin@example.test']);
        $admin->forceFill(['is_super_admin' => true])->save();

        $site = Site::create(['name' => 'Demo', 'slug' => 'demo', 'domains' => ['localhost']]);
        $site->users()->attach($admin->id, ['role' => Role::OWNER]);

        $projects = $site->collections()->create([
            'name' => 'Projects', 'handle' => 'projects', 'settings' => ['slug_from' => 'title'],
        ]);
        $fields = [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text', 'is_required' => true],
            ['handle' => 'summary', 'label' => 'Summary', 'type' => 'textarea'],
            ['handle' => 'image', 'label' => 'Image', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'link', 'label' => 'Link', 'type' => 'url'],
            ['handle' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['choices' => ['web', 'branding', 'app']]],
            ['handle' => 'year', 'label' => 'Year', 'type' => 'number', 'options' => ['integer' => true]],
        ];
        foreach ($fields as $i => $field) {
            $projects->fields()->create($field + ['sort_order' => $i]);
        }

        foreach ([['Website for a bakery', 'web', 2025], ['Brand refresh', 'branding', 2024], ['Booking app', 'app', 2026]] as [$title, $category, $year]) {
            $save($projects->load('fields'), null, [
                'status' => 'published',
                'data' => ['title' => $title, 'summary' => 'Sample project for the demo site.', 'category' => $category, 'year' => $year],
            ], $admin);
        }

        [, $plain] = ApiKey::generate($site, 'Demo frontend', ['read', 'preview']);

        $this->command->info('Admin login: admin@example.test / password  (local only)');
        $this->command->info("Demo API key: $plain");
    }
}
