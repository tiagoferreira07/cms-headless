<?php

namespace Database\Seeders;

use App\Models\ApiKey;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data for local development and client demos only:
 * the client site, two users (admin and editor), example pages, menus, settings and content, and a read API key.
 * Both users get the password in CMS_DEMO_PASSWORD, or a random one printed in the terminal,
 * so a demo put online never opens with a known password.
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

        if (Site::query()->whereHas('collections')->orWhereHas('pages')->exists()) {
            $this->command?->warn('Skipped: the site already has content. Use "php artisan migrate:fresh --seed" to start over.');

            return;
        }

        $site = Site::current();
        $site->update(['name' => config('cms.site.demo_name'), 'domains' => ['localhost']]);

        $password = (string) config('cms.demo.password');
        $passwordIsRandom = $password === '';
        if ($passwordIsRandom) {
            $password = Str::password(16, symbols: false);
        }

        $admin = $this->user('Administrador', 'admin@example.test', $password);
        $admin->forceFill(['is_super_admin' => true])->save();
        $site->users()->syncWithoutDetaching([$admin->id => ['role' => Role::OWNER]]);

        $editor = $this->user('Editora de conteúdos', 'editor@example.test', $password);
        $site->users()->syncWithoutDetaching([$editor->id => ['role' => Role::EDITOR]]);

        $this->callWith(DemoContentSeeder::class, ['site' => $site, 'author' => $admin]);

        [, $plain] = ApiKey::generate($site, 'Frontend de demonstração', ['read', 'preview']);

        $this->command?->newLine();
        $this->command?->info('Site:          '.url('/'));
        $this->command?->info('Painel:        '.url('/admin'));
        $this->command?->info('Admin:         admin@example.test');
        $this->command?->info('Editora:       editor@example.test');
        if ($passwordIsRandom) {
            $this->command?->info("Palavra-passe: $password");
            $this->command?->line('  (aleatória e só aparece agora; para escolheres uma, define CMS_DEMO_PASSWORD no .env antes de carregar a demonstração)');
        } else {
            $this->command?->info('Palavra-passe: a de CMS_DEMO_PASSWORD, no .env');
        }
        $this->command?->info("Chave da API:  $plain");
        $this->command?->line('  (só aparece agora; podes criar outra no painel, em "Chaves de API")');
    }

    /** A demo user with the given password (also set on a demo user left from an earlier run). */
    private function user(string $name, string $email, string $password): User
    {
        $user = User::firstWhere('email', $email) ?? User::factory()->make(['name' => $name, 'email' => $email]);
        $user->password = $password;
        $user->save();

        return $user;
    }
}
