<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** OpenAPI of the public API (Scramble): who can read it, and docs/openapi.json kept in step with the code. */
class ApiDocumentationTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_only_a_signed_in_super_admin_reads_the_documentation_outside_a_local_machine(): void
    {
        $this->get('/docs/api')->assertForbidden();
        $this->getJson('/docs/api.json')->assertForbidden();

        $owner = $this->member($this->makeSite(), 'owner');
        $this->actingAs($owner)->getJson('/docs/api.json')->assertForbidden();

        $this->actingAs($this->superAdmin())->get('/docs/api')->assertOk();
        $this->actingAs($this->superAdmin())->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('info.title', 'API pública do CMS')
            ->assertJsonPath('paths./content/{handle}.get.summary', 'Registos de uma coleção')
            ->assertJsonStructure(['components' => ['securitySchemes' => ['http']]]);
    }

    public function test_the_committed_docs_openapi_json_matches_the_code(): void
    {
        Artisan::call('scramble:export', ['--stdout' => true]);
        $generated = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $committed = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        // The server address comes from APP_URL, which differs per machine: compare the rest.
        unset($generated['servers'], $committed['servers']);
        $this->assertSame($committed, $generated, 'docs/openapi.json está desatualizado: corra `php artisan scramble:export`.');
    }
}
