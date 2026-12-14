<?php

namespace Tests\Feature;

use App\Models\ContentCollection;
use App\Models\Media;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * Each field type of the collection builder: which values it accepts, which it refuses,
 * and how an accepted value is stored.
 */
class FieldTypesTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    /** A collection with a single field "value" of the given type. */
    private function collectionWith(Site $site, string $type, array $options = [], string $handle = 'things'): ContentCollection
    {
        return $this->makeCollection($site, $handle, [
            ['handle' => 'value', 'label' => 'Value', 'type' => $type, 'options' => $options],
        ]);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: mixed}> */
    public static function refusedValues(): array
    {
        return [
            'text longer than its max' => ['text', ['max' => 5], 'too long'],
            'text that is not a string' => ['text', [], ['a']],
            'number below its min' => ['number', ['min' => 10], 5],
            'number above its max' => ['number', ['max' => 10], 11],
            'decimal in an integer field' => ['number', ['integer' => true], 1.5],
            'number that is text' => ['number', [], 'ten'],
            'boolean that is a word' => ['boolean', [], 'maybe'],
            'date in another format' => ['date', [], '12/12/2026'],
            'datetime that is not a date' => ['datetime', [], 'tomorrow-ish'],
            'invalid email' => ['email', [], 'ana@'],
            'javascript url' => ['url', [], 'javascript:alert(1)'],
            'ftp url' => ['url', [], 'ftp://example.test/file'],
            'color that is a word' => ['color', [], 'red'],
            'color with a line break after it' => ['color', [], "#1a2b3c\n"],
            'link with a line break after it' => ['link', [], "/contactos\n"],
            'select value outside the choices' => ['select', ['choices' => ['a', 'b']], 'c'],
            'multiple select with one wrong item' => ['select', ['choices' => ['a', 'b'], 'multiple' => true], ['a', 'c']],
            'single select sent as a list' => ['select', ['choices' => ['a', 'b']], ['a']],
            'json that is a string' => ['json', [], 'not json'],
            'media id that is not a uuid' => ['media', [], 'abc'],
            'media id that does not exist' => ['media', [], '0195f1d2-0000-7000-8000-000000000000'],
            'block without a type' => ['blocks', [], [['data' => []]]],
            'block with an extra key' => ['blocks', [], [['type' => 'hero', 'data' => [], 'html' => 'x']]],
            'block of a type that is not allowed' => ['blocks', ['blocks' => ['hero']], [['type' => 'gallery', 'data' => []]]],
        ];
    }

    #[DataProvider('refusedValues')]
    public function test_an_invalid_value_is_refused_with_an_error_on_the_field(string $type, array $options, mixed $value): void
    {
        $collection = $this->collectionWith($this->makeSite(), $type, $options);

        try {
            $this->makeEntry($collection, ['value' => $value]);
            $this->fail("A {$type} field accepted ".json_encode($value).'.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty(
                array_filter(array_keys($e->errors()), fn (string $key) => str_starts_with($key, 'data.value')),
                'The error is not on the field: '.json_encode($e->errors()),
            );
        }

        $this->assertSame(0, $collection->entries()->count());
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: mixed, 3: mixed}> */
    public static function storedValues(): array
    {
        return [
            'integer from a numeric string' => ['number', ['integer' => true], '42', 42],
            'decimal from a numeric string' => ['number', [], '2.5', 2.5],
            'boolean from "1"' => ['boolean', [], '1', true],
            'boolean from "0"' => ['boolean', [], '0', false],
            'date as sent' => ['date', [], '2026-12-12', '2026-12-12'],
            'https url as sent' => ['url', [], 'https://example.test/a', 'https://example.test/a'],
            'color in lower case' => ['color', [], '#1A2B3C', '#1a2b3c'],
            'multiple select as a list' => ['select', ['choices' => ['a', 'b'], 'multiple' => true], ['b', 'a'], ['b', 'a']],
            'json object as sent' => ['json', [], ['a' => ['b' => 1]], ['a' => ['b' => 1]]],
        ];
    }

    #[DataProvider('storedValues')]
    public function test_a_valid_value_is_stored_in_its_clean_form(string $type, array $options, mixed $sent, mixed $stored): void
    {
        $collection = $this->collectionWith($this->makeSite(), $type, $options);

        $entry = $this->makeEntry($collection, ['value' => $sent]);

        $this->assertSame($stored, $entry->data['value']);
    }

    public function test_an_optional_field_left_out_is_stored_as_null(): void
    {
        $collection = $this->collectionWith($this->makeSite(), 'text');

        $entry = $this->makeEntry($collection, []);

        $this->assertArrayHasKey('value', $entry->data);
        $this->assertNull($entry->data['value']);
    }

    public function test_html_inside_blocks_is_cleaned_at_every_level(): void
    {
        $collection = $this->collectionWith($this->makeSite(), 'blocks');

        $entry = $this->makeEntry($collection, ['value' => [
            ['type' => 'hero', 'data' => [
                'title' => '<b>Hi</b><script>alert(1)</script>',
                'cards' => [['text' => '<img src="x" onerror="steal()">']],
                'count' => 3,
            ]],
        ]]);

        $block = $entry->data['value'][0]['data'];
        $this->assertStringContainsString('<b>Hi</b>', $block['title']);
        $this->assertStringNotContainsString('<script', $block['title']);
        $this->assertStringNotContainsString('onerror', $block['cards'][0]['text']);
        $this->assertSame(3, $block['count']);
    }

    public function test_media_of_another_site_is_refused_and_deleted_media_is_dropped(): void
    {
        $site = $this->makeSite('mine');
        $other = $this->makeSite('other');
        $collection = $this->collectionWith($site, 'media');
        $gallery = $this->collectionWith($site, 'media', ['multiple' => true], 'galleries');
        $ownMedia = $this->makeMedia($site);
        $foreignMedia = $this->makeMedia($other);
        $deletedMedia = tap($this->makeMedia($site))->delete();

        $this->assertSame($ownMedia->id, $this->makeEntry($collection, ['value' => $ownMedia->id])->data['value']);

        try {
            $this->makeEntry($collection, ['value' => $foreignMedia->id]);
            $this->fail('Media of another site was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.value', $e->errors());
        }

        // A file deleted with "Apagar mesmo assim" stops showing, and the content that used it can still be saved.
        $this->assertNull($this->makeEntry($collection, ['value' => $deletedMedia->id])->data['value']);
        $this->assertSame([$ownMedia->id], $this->makeEntry($gallery, ['value' => [$deletedMedia->id, $ownMedia->id]])->data['value']);
    }

    /** @return array<string, array{0: string|null, 1: string, 2: string|null}> accept, MIME type of the file, error (null: accepted) */
    public static function mediaAccept(): array
    {
        return [
            'image field with a JPEG' => ['image', 'image/jpeg', null],
            'image field with an MP4 video' => ['image', 'video/mp4', 'Escolha uma imagem.'],
            'image field with a PDF' => ['image', 'application/pdf', 'Escolha uma imagem.'],
            'video field with an MP4' => ['video', 'video/mp4', null],
            'video field with a WebM' => ['video', 'video/webm', null],
            'video field with a QuickTime video' => ['video', 'video/quicktime', 'Escolha um vídeo MP4 ou WebM.'],
            'video field with an image' => ['video', 'image/png', 'Escolha um vídeo MP4 ou WebM.'],
            'any file field with a PDF' => ['any', 'application/pdf', null],
            'field without accept with a video' => [null, 'video/mp4', null],
        ];
    }

    #[DataProvider('mediaAccept')]
    public function test_a_media_field_takes_only_the_kind_of_file_it_accepts(?string $accept, string $mimeType, ?string $error): void
    {
        $site = $this->makeSite();
        $collection = $this->collectionWith($site, 'media', array_filter(['accept' => $accept]));
        $media = $this->makeMedia($site, $mimeType);

        try {
            $entry = $this->makeEntry($collection, ['value' => $media->id]);
            $this->assertNull($error, "The field accepted a file of type $mimeType.");
            $this->assertSame($media->id, $entry->data['value']);
        } catch (ValidationException $e) {
            $this->assertSame(['data.value' => [$error]], $e->errors());
        }
    }

    public function test_each_file_of_a_multiple_media_field_must_be_of_the_kind_it_accepts(): void
    {
        $site = $this->makeSite();
        $gallery = $this->collectionWith($site, 'media', ['accept' => 'image', 'multiple' => true]);
        $photo = $this->makeMedia($site, 'image/jpeg');
        $video = $this->makeMedia($site, 'video/mp4');

        try {
            $this->makeEntry($gallery, ['value' => [$photo->id, $video->id]]);
            $this->fail('A gallery of images accepted a video.');
        } catch (ValidationException $e) {
            $this->assertSame(['data.value.1' => ['Escolha uma imagem.']], $e->errors());
        }

        $this->assertSame(0, $gallery->entries()->count());
    }

    public function test_the_collection_builder_takes_image_video_or_any_as_what_a_media_field_accepts(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $url = "/api/admin/sites/{$site->id}/collections";
        $media = fn (string $accept) => ['handle' => 'file', 'label' => 'Ficheiro', 'type' => 'media', 'options' => ['accept' => $accept]];

        $this->postJson($url, ['name' => 'Vídeos', 'handle' => 'videos', 'fields' => [$media('video')]])
            ->assertCreated()
            ->assertJsonPath('fields.0.options.accept', 'video');
        $this->postJson($url, ['name' => 'Sons', 'handle' => 'sons', 'fields' => [$media('audio')]])
            ->assertJsonValidationErrors('fields.0.options.accept');

        $this->assertSame(['videos'], $site->collections()->pluck('handle')->all());
    }

    public function test_a_relation_to_a_deleted_entry_is_dropped_so_the_entry_can_be_saved_again(): void
    {
        $site = $this->makeSite();
        $authors = $this->makeCollection($site, 'authors', [['handle' => 'title', 'label' => 'Name', 'type' => 'text']]);
        $posts = $this->collectionWith($site, 'relation', ['collection' => 'authors', 'multiple' => true], 'posts');
        $ana = $this->makeEntry($authors, ['title' => 'Ana']);
        $rui = $this->makeEntry($authors, ['title' => 'Rui']);
        $rui->delete();

        $this->assertSame([$ana->id], $this->makeEntry($posts, ['value' => [$ana->id, $rui->id]])->data['value']);
    }

    public function test_a_relation_only_accepts_entries_of_its_target_collection(): void
    {
        $site = $this->makeSite();
        $authors = $this->makeCollection($site, 'authors', [['handle' => 'title', 'label' => 'Name', 'type' => 'text']]);
        $tags = $this->makeCollection($site, 'tags', [['handle' => 'title', 'label' => 'Name', 'type' => 'text']]);
        $posts = $this->collectionWith($site, 'relation', ['collection' => 'authors', 'multiple' => true], 'posts');
        $ana = $this->makeEntry($authors, ['title' => 'Ana']);
        $tag = $this->makeEntry($tags, ['title' => 'News']);

        $this->assertSame([$ana->id], $this->makeEntry($posts, ['value' => [$ana->id]])->data['value']);

        $this->expectException(ValidationException::class);
        $this->makeEntry($posts, ['value' => [$tag->id]]);
    }

    public function test_a_multiple_relation_refuses_the_same_entry_twice(): void
    {
        $site = $this->makeSite();
        $authors = $this->makeCollection($site, 'authors', [['handle' => 'title', 'label' => 'Name', 'type' => 'text']]);
        $posts = $this->collectionWith($site, 'relation', ['collection' => 'authors', 'multiple' => true], 'posts');
        $ana = $this->makeEntry($authors, ['title' => 'Ana']);

        $this->expectException(ValidationException::class);
        $this->makeEntry($posts, ['value' => [$ana->id, $ana->id]]);
    }

    private function makeMedia(Site $site, string $mimeType = 'image/jpeg'): Media
    {
        $media = new Media(['alt' => null]);
        $media->forceFill([
            'site_id' => $site->id, 'disk' => 'public', 'path' => 'x/a.jpg',
            'filename' => 'a.jpg', 'mime_type' => $mimeType, 'size' => 10,
        ])->save();

        return $media;
    }
}
