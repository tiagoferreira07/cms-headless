<?php

namespace Tests\Feature;

use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Blocks\BlockValidator;
use App\Models\Media;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class PageBlocksTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_the_block_catalogue_lists_the_base_components_with_their_fields(): void
    {
        Sanctum::actingAs($this->member($this->makeSite(), Role::VIEWER));

        $response = $this->getJson('/api/admin/blocks')->assertOk();

        $this->assertSame(
            ['slideshow', 'hero', 'text', 'image-text', 'gallery', 'cards', 'testimonials', 'faq', 'cta', 'contact-form', 'collection-list'],
            $response->json('data.*.type'),
        );
        $cards = collect($response->json('data'))->firstWhere('type', 'cards');
        $repeater = collect($cards['fields'])->firstWhere('handle', 'cards');
        $this->assertSame('repeater', $repeater['type']);
        $this->assertSame(['title', 'text', 'image', 'link'], array_column($repeater['options']['fields'], 'handle'));
    }

    public function test_every_block_renders_its_example_inside_a_wrapper_with_its_id(): void
    {
        $site = $this->makeSite();
        $registry = app(BlockRegistry::class);
        $blocks = array_values(array_map(
            fn ($block) => ['id' => 'b-'.$block->type(), 'type' => $block->type(), 'data' => $block->example()],
            $registry->all(),
        ));

        $clean = app(BlockValidator::class)->validate($site, $blocks);
        $html = app(BlockRenderer::class)->render($site, $clean, preview: true);

        foreach ($registry->types() as $type) {
            $this->assertStringContainsString('data-block-id="b-'.$type.'" data-block-type="'.$type.'"', $html);
        }
        $this->assertStringContainsString('Fazemos sites que trabalham por si', $html);
    }

    public function test_block_errors_are_keyed_by_block_position_and_field_including_repeater_items(): void
    {
        $site = $this->makeSite();

        try {
            app(BlockValidator::class)->validate($site, [
                ['type' => 'hero', 'data' => ['title' => '']],
                ['type' => 'cards', 'data' => ['cards' => [['title' => 'Ok'], ['text' => 'sem título']]]],
                ['type' => 'unknown', 'data' => []],
                ['type' => 'cta', 'data' => ['title' => 'x', 'button_label' => 'Ir', 'button_url' => 'javascript:alert(1)']],
                ['type' => 'cta', 'data' => ['title' => 'x', 'button_label' => 'Ir', 'button_url' => '/\\evil.example']],
            ]);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(
                ['blocks.0.data.title', 'blocks.1.data.cards.1.title', 'blocks.2.type', 'blocks.3.data.button_url', 'blocks.4.data.button_url'],
                array_keys($e->errors()),
            );
        }
    }

    public function test_saved_blocks_get_ids_lose_unknown_keys_and_have_rich_text_cleaned(): void
    {
        $site = $this->makeSite();

        $clean = app(BlockValidator::class)->validate($site, [
            ['type' => 'text', 'data' => ['body' => '<p onclick="x()">Olá</p><script>alert(1)</script>', 'extra' => 'drop me']],
        ]);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', $clean[0]['id']);
        $this->assertSame(['title' => null, 'body' => '<p>Olá</p>', 'align' => null], $clean[0]['data']);
        $this->assertFalse($clean[0]['hidden']);
    }

    public function test_a_block_cannot_use_media_from_another_site(): void
    {
        $site = $this->makeSite();
        $other = $this->makeSite('other');
        $foreign = $this->makeMedia($other);

        $this->expectException(ValidationException::class);

        app(BlockValidator::class)->validate($site, [['type' => 'hero', 'data' => ['title' => 'Olá', 'image' => $foreign->id]]]);
    }

    public function test_rendering_turns_media_ids_into_images_and_skips_hidden_blocks(): void
    {
        $site = $this->makeSite();
        $media = $this->makeMedia($site);

        $html = app(BlockRenderer::class)->render($site, [
            ['id' => 'a', 'type' => 'hero', 'data' => ['title' => 'Visível', 'image' => $media->id], 'hidden' => false],
            ['id' => 'b', 'type' => 'text', 'data' => ['body' => '<p>Escondido</p>'], 'hidden' => true],
        ]);

        $this->assertStringContainsString('src="'.$media->url().'"', $html);
        $this->assertStringContainsString('alt="Fachada"', $html);
        $this->assertStringNotContainsString('Escondido', $html);
    }

    private function makeMedia($site): Media
    {
        $media = new Media(['alt' => 'Fachada']);
        $media->forceFill([
            'site_id' => $site->id, 'disk' => 'public', 'path' => 'media/a.jpg', 'filename' => 'a.jpg',
            'mime_type' => 'image/jpeg', 'size' => 100, 'width' => 800, 'height' => 600,
        ])->save();

        return $media;
    }
}
