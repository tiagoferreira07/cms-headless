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

    public function test_the_page_opens_only_on_a_local_machine(): void
    {
        $this->get('/docs/api')->assertForbidden();
        $this->actingAs($this->superAdmin())->getJson('/docs/api.json')->assertForbidden();

        $this->app['env'] = 'local';
        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('info.title', 'API pública do CMS')
            ->assertJsonPath('paths./content/{handle}.get.summary', 'Registos de uma coleção');
    }

    public function test_the_document_describes_the_answers_as_the_api_gives_them(): void
    {
        $document = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $data = fn (string $path, int $variant = 0) => data_get($document, "paths.{$path}.get.responses.200.content.application/json.schema")['anyOf'][$variant]['properties']['data']
            ?? data_get($document, "paths.{$path}.get.responses.200.content.application/json.schema.properties.data");

        $this->assertSame('object', $data('/settings')['type']);
        $this->assertSame([], $data('/settings')['additionalProperties']);
        $this->assertSame('object', $data('/content/{handle}/{idOrSlug}')['type']);
        $this->assertSame('array', $data('/content/{handle}')['type']);
        $this->assertSame('object', $data('/content/{handle}', 1)['type']);
        $this->assertSame(['id', 'parent_id', 'title', 'path', 'published_at', 'updated_at'], array_keys($data('/pages')['items']['properties']));
        $this->assertSame([['chave_bearer' => []], ['chave_header' => []]], $document['security']);
        $this->assertSame('deepObject', collect($document['paths']['/content/{handle}']['get']['parameters'])->firstWhere('name', 'filter')['style']);
        $this->assertArrayHasKey('401', $document['paths']['/settings']['get']['responses']);
        $options = $data('/collections')['items']['properties']['fields']['items']['properties']['options'];
        $this->assertContains('array', array_column($options['anyOf'], 'type'));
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
