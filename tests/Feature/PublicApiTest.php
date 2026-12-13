<?php

namespace Tests\Feature;

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class PublicApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_a_key_is_required(): void
    {
        $this->getJson('/api/v1/collections')->assertUnauthorized();
        $this->getJson('/api/v1/collections', ['X-Api-Key' => 'cms_wrong_key'])->assertUnauthorized();
    }

    public function test_a_key_is_accepted_in_the_x_api_key_header_but_not_in_the_query_string(): void
    {
        [, $plain] = $this->makeKey($this->makeSite());

        $this->getJson('/api/v1/collections', ['X-Api-Key' => $plain])->assertOk();
        $this->getJson('/api/v1/collections?api_key='.$plain)->assertUnauthorized();
        $this->getJson('/api/v1/collections?key='.$plain)->assertUnauthorized();
    }

    public function test_revoked_and_expired_keys_are_refused(): void
    {
        $site = $this->makeSite();
        [$key, $plain] = $this->makeKey($site);

        $this->withToken($plain)->getJson('/api/v1/collections')->assertOk();

        $key->forceFill(['revoked_at' => now()])->save();
        $this->withToken($plain)->getJson('/api/v1/collections')->assertUnauthorized();

        $key->forceFill(['revoked_at' => null, 'expires_at' => now()->subDay()])->save();
        $this->withToken($plain)->getJson('/api/v1/collections')->assertUnauthorized();
    }

    /** @return array<string, array{0: string}> */
    public static function publicApiPaths(): array
    {
        return [
            'collections' => ['/api/v1/collections'],
            'entry list' => ['/api/v1/content/projects?preview=1'],
            'one entry' => ['/api/v1/content/projects/hello?preview=1'],
            'pages' => ['/api/v1/pages?preview=1'],
            'menu' => ['/api/v1/menus/topo'],
            'settings' => ['/api/v1/settings'],
        ];
    }

    #[DataProvider('publicApiPaths')]
    public function test_a_key_without_the_read_ability_gets_403(string $path): void
    {
        $site = $this->makeSite();
        $this->makeEntry($this->makeCollection($site), ['title' => 'Hello'], 'draft');
        [, $previewOnly] = $this->makeKey($site, ['preview']);

        $this->withToken($previewOnly)->getJson($path)
            ->assertForbidden()
            ->assertExactJson(['message' => 'Esta chave de API não tem a permissão "read" (leitura), necessária para usar a API.']);
    }

    public function test_the_key_is_stored_only_as_a_hash(): void
    {
        [$key, $plain] = $this->makeKey($this->makeSite());

        $this->assertDatabaseMissing('api_keys', ['key_hash' => $plain]);
        $this->assertSame(hash('sha256', $plain), $key->key_hash);
        $this->assertArrayNotHasKey('key_hash', $key->toArray());
    }

    public function test_a_key_only_sees_its_own_site(): void
    {
        $siteA = $this->makeSite('a');
        $siteB = $this->makeSite('b');
        $this->makeEntry($this->makeCollection($siteA), ['title' => 'A project']);
        $this->makeEntry($this->makeCollection($siteB), ['title' => 'B secret']);
        [, $keyA] = $this->makeKey($siteA);

        $this->withToken($keyA)->getJson('/api/v1/content/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.title', 'A project')
            ->assertDontSee('B secret');
    }

    public function test_only_published_entries_are_listed(): void
    {
        $site = $this->makeSite();
        $c = $this->makeCollection($site);
        $this->makeEntry($c, ['title' => 'Live']);
        $this->makeEntry($c, ['title' => 'Draft'], 'draft');
        $this->makeEntry($c, ['title' => 'Later'], 'published', ['published_at' => now()->addWeek()->toIso8601String()]);
        [, $key] = $this->makeKey($site);

        $this->withToken($key)->getJson('/api/v1/content/projects')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.title', 'Live')
            ->assertHeader('Cache-Control', 'max-age=60, private');
    }

    public function test_preview_needs_the_preview_ability(): void
    {
        $site = $this->makeSite();
        $c = $this->makeCollection($site);
        $this->makeEntry($c, ['title' => 'Draft'], 'draft');
        [, $readOnly] = $this->makeKey($site);
        [, $preview] = $this->makeKey($site, ['read', 'preview']);

        $this->withToken($readOnly)->getJson('/api/v1/content/projects?preview=1')->assertJsonCount(0, 'data');
        $this->withToken($preview)->getJson('/api/v1/content/projects?preview=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'draft')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_filters_sort_and_pagination(): void
    {
        $site = $this->makeSite();
        $c = $this->makeCollection($site);
        $this->makeEntry($c, ['title' => 'Alpha', 'category' => 'web', 'year' => 2023]);
        $this->makeEntry($c, ['title' => 'Beta', 'category' => 'app', 'year' => 2025]);
        $this->makeEntry($c, ['title' => 'Gamma', 'category' => 'web', 'year' => 2026]);
        [, $key] = $this->makeKey($site);
        $api = $this->withToken($key);

        $api->getJson('/api/v1/content/projects?filter[category]=web&sort=title')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.data.title', 'Alpha')
            ->assertJsonPath('data.1.data.title', 'Gamma');

        $api->getJson('/api/v1/content/projects?filter[year][gte]=2025&sort=-year')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.data.year', 2026);

        $api->getJson('/api/v1/content/projects?filter[title][contains]=amm')
            ->assertJsonCount(1, 'data');

        $api->getJson('/api/v1/content/projects?filter[category][in]=app,web&per_page=2&sort=title')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $api->getJson('/api/v1/content/projects?fields=title')
            ->assertJsonMissingPath('data.0.data.year')
            ->assertJsonPath('data.0.data.title', 'Gamma');
    }

    public function test_unknown_fields_and_operators_are_rejected(): void
    {
        $site = $this->makeSite();
        $this->makeCollection($site);
        [, $key] = $this->makeKey($site);

        $this->withToken($key)->getJson('/api/v1/content/projects?filter[password]=x')->assertUnprocessable();
        $this->withToken($key)->getJson('/api/v1/content/projects?filter[year][drop]=1')->assertUnprocessable();
        $this->withToken($key)->getJson('/api/v1/content/projects?sort=-secret')->assertUnprocessable();
        $this->withToken($key)->getJson('/api/v1/content/projects?per_page=1000')->assertUnprocessable();
    }

    public function test_show_by_slug_or_id(): void
    {
        $site = $this->makeSite();
        $entry = $this->makeEntry($this->makeCollection($site), ['title' => 'Hello World']);
        [, $key] = $this->makeKey($site);

        $this->assertSame('hello-world', $entry->slug);
        $this->withToken($key)->getJson('/api/v1/content/projects/hello-world')->assertJsonPath('data.id', $entry->id);
        $this->withToken($key)->getJson('/api/v1/content/projects/'.$entry->id)->assertJsonPath('data.slug', 'hello-world');
        $this->withToken($key)->getJson('/api/v1/content/projects/nope')->assertNotFound();
    }

    public function test_media_is_expanded_and_relations_can_be_included(): void
    {
        $site = $this->makeSite();
        $authors = $this->makeCollection($site, 'authors', [['handle' => 'title', 'label' => 'Name', 'type' => 'text']]);
        $posts = $this->makeCollection($site, 'posts', [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text'],
            ['handle' => 'cover', 'label' => 'Cover', 'type' => 'media'],
            ['handle' => 'author', 'label' => 'Author', 'type' => 'relation', 'options' => ['collection' => 'authors']],
        ]);
        $media = new Media(['alt' => 'A cover']);
        $media->forceFill(['site_id' => $site->id, 'disk' => 'public', 'path' => 'x/cover.jpg', 'filename' => 'cover.jpg', 'mime_type' => 'image/jpeg', 'size' => 10])->save();
        $author = $this->makeEntry($authors, ['title' => 'Ana']);
        $this->makeEntry($posts, ['title' => 'Post', 'cover' => $media->id, 'author' => $author->id]);
        [, $key] = $this->makeKey($site);

        $this->withToken($key)->getJson('/api/v1/content/posts')
            ->assertJsonPath('data.0.data.cover.alt', 'A cover')
            ->assertJsonPath('data.0.data.author', $author->id);

        $this->withToken($key)->getJson('/api/v1/content/posts?include=author')
            ->assertJsonPath('data.0.data.author.data.title', 'Ana');
    }

    public function test_singletons_return_one_object(): void
    {
        $site = $this->makeSite();
        $contact = $this->makeCollection($site, 'contact', [['handle' => 'phone', 'label' => 'Phone', 'type' => 'text']], 'singleton');
        [, $key] = $this->makeKey($site);

        $this->withToken($key)->getJson('/api/v1/content/contact')->assertNotFound();

        $this->makeEntry($contact, ['phone' => '+351 900 000 000']);
        $this->withToken($key)->getJson('/api/v1/content/contact')->assertJsonPath('data.data.phone', '+351 900 000 000');
    }
}
