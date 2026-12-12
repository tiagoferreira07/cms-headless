<?php

namespace Database\Seeders;

use App\Models\ApiKey;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Database\Seeder;

/**
 * Demo data for local development and client demos only:
 * the client site, two users (admin and editor), example content and a read API key.
 * Runs once: if the site already has content, it does nothing.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipped: demo data is not seeded in production. Use "php artisan cms:admin" instead.');

            return;
        }

        if (Site::query()->whereHas('collections')->exists()) {
            $this->command?->warn('Skipped: the site already has content. Use "php artisan migrate:fresh --seed" to start over.');

            return;
        }

        $site = Site::current();
        $site->update(['name' => config('cms.site.demo_name'), 'domains' => ['localhost']]);

        $admin = $this->user('Administrador', 'admin@example.test');
        $admin->forceFill(['is_super_admin' => true])->save();
        $site->users()->syncWithoutDetaching([$admin->id => ['role' => Role::OWNER]]);

        $editor = $this->user('Editora de conteúdos', 'editor@example.test');
        $site->users()->syncWithoutDetaching([$editor->id => ['role' => Role::EDITOR]]);

        $this->callWith(DemoContentSeeder::class, ['site' => $site, 'author' => $admin]);

        [, $plain] = ApiKey::generate($site, 'Frontend de demonstração', ['read', 'preview']);

        $this->command?->newLine();
        $this->command?->info('Painel:      '.url('/admin'));
        $this->command?->info('Admin:       admin@example.test / password');
        $this->command?->info('Editora:     editor@example.test / password');
        $this->command?->info("Chave da API: $plain");
        $this->command?->line('  (só aparece agora; podes criar outra no painel, em "Chaves de API")');
    }

    /** A demo user with the password "password". */
    private function user(string $name, string $email): User
    {
        return User::firstWhere('email', $email) ?? User::factory()->create(['name' => $name, 'email' => $email]);
    }
}
