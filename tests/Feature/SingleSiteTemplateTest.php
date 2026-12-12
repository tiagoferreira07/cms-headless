<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class SingleSiteTemplateTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_the_seeder_builds_one_demo_site_and_runs_only_once(): void
    {
        Storage::fake('public');

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $site = Site::sole();
        $this->assertSame('Oficina Norte', $site->name);
        $this->assertEqualsCanonicalizing(
            ['pagina-inicial', 'projetos', 'equipa', 'artigos', 'contactos'],
            $site->collections()->pluck('handle')->all(),
        );
        $this->assertSame(4, $site->collections()->firstWhere('handle', 'projetos')->entries()->count());
        $this->assertSame(Role::OWNER, User::firstWhere('email', 'admin@example.test')->roleIn($site));
        $this->assertSame(Role::EDITOR, User::firstWhere('email', 'editor@example.test')->roleIn($site));
        $this->assertSame(1, $site->apiKeys()->count());
    }

    public function test_the_seeder_does_nothing_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('sites', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_seeded_content_is_served_by_the_public_api(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        [, $key] = $this->makeKey(Site::sole());

        $this->withToken($key)->getJson('/api/v1/content/artigos?include=autor')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.data.autor.data.nome', 'Inês Moreira');

        $this->withToken($key)->getJson('/api/v1/content/contactos')
            ->assertOk()
            ->assertJsonPath('data.data.email', 'ola@oficinanorte.pt');
    }

    public function test_sites_cannot_be_created_or_deleted_through_the_api(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/admin/sites', ['name' => 'Another', 'slug' => 'another'])->assertMethodNotAllowed();
        $this->deleteJson("/api/admin/sites/{$site->id}")->assertMethodNotAllowed();
        $this->assertDatabaseCount('sites', 1);
    }

    public function test_the_admin_command_creates_the_site_on_a_fresh_install(): void
    {
        config(['cms.site.name' => 'Padaria Central']);

        $this->artisan('cms:admin', ['email' => 'dono@example.test', '--password' => 'segredo-forte-123'])->assertSuccessful();

        $site = Site::sole();
        $this->assertSame('padaria-central', $site->slug);
        $this->assertSame(Role::OWNER, $site->users()->sole()->pivot->role);
    }

    public function test_the_admin_command_reuses_the_existing_site(): void
    {
        $site = $this->makeSite();

        $this->artisan('cms:admin', ['email' => 'dono@example.test', '--password' => 'segredo-forte-123'])->assertSuccessful();

        $this->assertSame($site->id, Site::sole()->id);
        $this->assertTrue($site->users()->where('email', 'dono@example.test')->exists());
    }

    public function test_the_demo_website_shows_published_content_only(): void
    {
        $site = $this->makeSite();
        $projects = $this->makeCollection($site, 'projetos', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
        ]);
        $projects->update(['settings' => ['slug_from' => 'titulo']]);
        $this->makeEntry($projects, ['titulo' => 'Projeto <b>publicado</b>']);
        $this->makeEntry($projects, ['titulo' => 'Projeto em rascunho'], 'draft');

        $this->get('/')
            ->assertOk()
            ->assertSee('Projeto &lt;b&gt;publicado&lt;/b&gt;', false)
            ->assertDontSee('Projeto em rascunho');
    }

    public function test_the_demo_website_works_before_any_content_exists(): void
    {
        $this->get('/')->assertOk()->assertSee('Ainda não há nada publicado.');
    }
}
