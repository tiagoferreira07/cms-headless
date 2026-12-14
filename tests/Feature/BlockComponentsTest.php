<?php

namespace Tests\Feature;

use App\Blocks\Block;
use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Blocks\BlockValidator;
use App\Fields\FieldTypes;
use App\Models\Field;
use App\Models\Media;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * Every component in the BlockRegistry, with no hand-written list: a new class in app/Blocks is covered
 * as soon as it exists. Each one keeps its example when saved, draws it, draws with only its required
 * fields, escapes what editors type, refuses unsafe links, and does the same through the editor's preview.
 */
class BlockComponentsTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private const SCRIPT = '<script>alert(1)</script>';

    private const HOSTILE_HTML = '<p>Olá</p><script>alert(1)</script><a href="javascript:alert(1)">ligação</a><img src="/x.jpg" onerror="alert(1)">';

    /**
     * Fields a view shows only in another state: the contact form's thank-you appears after sending,
     * and a slide's video plays only on a slide of kind "vídeo" (the filled slides are photos).
     */
    private const SHOWN_ELSEWHERE = ['contact-form' => ['success_message'], 'slideshow' => ['video']];

    private Site $site;

    private Media $media;

    /** The file for media fields that take only videos (accept "video"). */
    private Media $video;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
        $this->media = new Media(['alt' => 'Fachada']);
        $this->media->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => 'media/fachada.jpg', 'filename' => 'fachada.jpg',
            'mime_type' => 'image/jpeg', 'size' => 100, 'width' => 800, 'height' => 600,
        ])->save();
        $this->video = new Media(['alt' => null]);
        $this->video->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => 'media/estudio.mp4', 'filename' => 'estudio.mp4',
            'mime_type' => 'video/mp4', 'size' => 100,
        ])->save();
    }

    public function test_every_component_keeps_its_example_when_saved_and_draws_its_texts(): void
    {
        foreach ($this->blocks() as $type => $block) {
            $clean = $this->validate($type, $block->example());

            $saved = $clean[0]['data'];
            $this->assertSame($saved, array_replace_recursive($saved, $block->example()),
                "O exemplo de [$type] muda ao gravar: usa campos que não existem ou valores que a validação altera.");
            $this->assertDrawn($block, $clean, $this->render($clean, preview: true));
        }
    }

    public function test_every_component_draws_with_only_its_required_fields(): void
    {
        foreach ($this->blocks() as $type => $block) {
            foreach ([false, true] as $withItems) {
                $clean = $this->validate($type, $this->fill($block->fieldModels(), 'Mínimo', '<p>Mínimo</p>', requiredOnly: true, withItems: $withItems));

                $this->assertDrawn($block, $clean, $this->render($clean, preview: true));
                $this->assertSafe($type, $this->render($clean, preview: false));
            }
        }
    }

    public function test_every_component_draws_every_field_with_typed_html_escaped_and_rich_text_cleaned(): void
    {
        foreach ($this->blocks() as $type => $block) {
            $clean = $this->validate($type, $this->hostile($block));

            $preview = $this->render($clean, preview: true);
            $this->assertDrawn($block, $clean, $preview);
            $this->assertStringContainsString(e(self::SCRIPT), $preview, "O componente [$type] não mostra o texto escrito, escapado.");
            $this->assertSafe($type, $this->render($clean, preview: false));
        }
    }

    public function test_every_link_field_refuses_javascript_and_other_unsafe_addresses(): void
    {
        $checked = 0;

        foreach ($this->blocks() as $type => $block) {
            foreach ($this->linkPaths($block->fieldModels()) as $path) {
                foreach (['javascript:alert(1)', 'JavaScript:alert(1)', ' javascript:alert(1)', "java\tscript:alert(1)", 'data:text/html,x', '//evil.example'] as $unsafe) {
                    $data = $this->hostile($block);
                    data_set($data, $path, $unsafe);

                    try {
                        $this->validate($type, $data, failOnError: false);
                        $this->fail("O link [$path] de [$type] aceita «{$unsafe}».");
                    } catch (ValidationException $e) {
                        $this->assertArrayHasKey("blocks.0.data.$path", $e->errors());
                    }
                }
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked, 'Nenhum componente tem campos de link.');
    }

    public function test_the_editor_preview_draws_every_component_safely_and_refuses_unsafe_links(): void
    {
        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
        $post = fn (string $type, array $data) => $this->postJson(
            "/api/admin/sites/{$this->site->id}/preview/render",
            ['page' => ['title' => 'Rascunho', 'blocks' => [['id' => 'b1', 'type' => $type, 'data' => $data]]]],
        );

        foreach ($this->blocks() as $type => $block) {
            $variants = [
                $block->example(),
                $this->fill($block->fieldModels(), 'Mínimo', '<p>Mínimo</p>', requiredOnly: true, withItems: true),
                $this->hostile($block),
            ];
            foreach ($variants as $data) {
                $html = $post($type, $data)->assertOk()->json('html');

                $this->assertDrawn($block, $this->validate($type, $data), $html);
            }

            foreach ($this->linkPaths($block->fieldModels()) as $path) {
                $data = $this->hostile($block);
                data_set($data, $path, 'javascript:alert(1)');

                $post($type, $data)->assertUnprocessable()
                    ->assertJsonValidationErrors(["blocks.0.data.$path"])
                    ->assertJsonMissingPath('html');
            }
        }
    }

    public function test_the_collection_list_shows_the_latest_published_entries_of_its_collection_escaped(): void
    {
        $projects = $this->makeCollection($this->site, 'projetos');
        $this->makeEntry($projects, ['title' => 'Antigo'], extra: ['published_at' => now()->subDays(3)]);
        $this->makeEntry($projects, ['title' => 'Recente'], extra: ['published_at' => now()->subDay()]);
        $this->makeEntry($projects, ['title' => self::SCRIPT], extra: ['published_at' => now()->subHour()]);
        $this->makeEntry($projects, ['title' => 'Rascunho'], 'draft');
        $this->makeEntry($this->makeCollection($this->site, 'noticias'), ['title' => 'Outra coleção']);

        $clean = $this->validate('collection-list', ['collection' => 'projetos', 'limit' => 2]);
        $html = $this->render($clean, preview: false);

        $this->assertStringContainsString(e(self::SCRIPT), $html);
        $this->assertStringContainsString('Recente', $html);
        $this->assertSafe('collection-list', $html);
        foreach (['Antigo', 'Rascunho', 'Outra coleção'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    /** @return array<string, Block> */
    private function blocks(): array
    {
        $blocks = app(BlockRegistry::class)->all();
        $this->assertNotEmpty($blocks);

        return $blocks;
    }

    /**
     * The block saved through the validator, as SavePage and the preview do it.
     *
     * @return list<array{id: string, type: string, data: array<string, mixed>, hidden: bool}>
     */
    private function validate(string $type, array $data, bool $failOnError = true): array
    {
        try {
            return app(BlockValidator::class)->validate($this->site, [['id' => 'b1', 'type' => $type, 'data' => $data]]);
        } catch (ValidationException $e) {
            if ($failOnError) {
                $this->fail("Os dados de [$type] não passam a validação: ".json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }

            throw $e;
        }
    }

    private function render(array $blocks, bool $preview): string
    {
        return app(BlockRenderer::class)->render($this->site, $blocks, $preview);
    }

    /** Every field filled: text with a script tag, rich text with a script and unsafe attributes, a safe link, an image. */
    private function hostile(Block $block): array
    {
        return $this->fill($block->fieldModels(), self::SCRIPT, self::HOSTILE_HTML, requiredOnly: false, withItems: true);
    }

    /**
     * Values for a block's fields; repeaters get one item when $withItems (or when required).
     *
     * @param  list<Field>  $fields
     * @return array<string, mixed>
     */
    private function fill(array $fields, string $text, string $html, bool $requiredOnly, bool $withItems): array
    {
        $data = [];

        foreach ($fields as $field) {
            if ($requiredOnly && ! $field->is_required && ! ($field->type === 'repeater' && $withItems)) {
                continue;
            }
            $multiple = (bool) $field->option('multiple', false);

            $value = match ($field->type) {
                'text', 'textarea' => mb_substr($text, 0, (int) $field->option('max', 255)),
                'richtext' => $html,
                'link' => '/contactos',
                'url' => 'https://example.test',
                'email' => 'ana@example.test',
                'number' => $field->option('min', 1),
                'boolean' => true,
                'date' => '2026-01-01',
                'datetime' => '2026-01-01 10:00:00',
                'color' => '#112233',
                'select' => $field->option('choices')[0],
                'media' => $this->mediaFor($field)->id,
                'repeater' => $withItems || $field->is_required
                    ? [$this->fill(FieldTypes::subFields($field), $text, $html, $requiredOnly, $withItems)]
                    : null,
                default => throw new LogicException("Sem valor de teste para o tipo [{$field->type}]: acrescenta-o aqui."),
            };

            $data[$field->handle] = $multiple && $value !== null ? [$value] : $value;
        }

        return $data;
    }

    /**
     * The block is drawn inside its wrapper, shows what was saved (texts escaped, rich text as cleaned,
     * links as href, images as src) and carries no script, javascript: link or event handler.
     *
     * @param  list<array{id: string, type: string, data: array<string, mixed>, hidden: bool}>  $clean
     */
    private function assertDrawn(Block $block, array $clean, string $html): void
    {
        $type = $block->type();
        $this->assertStringContainsString('data-block-id="b1" data-block-type="'.$type.'"', $html, "O componente [$type] não foi desenhado.");

        $skip = self::SHOWN_ELSEWHERE[$type] ?? [];
        foreach ($this->expectedTexts($block->fieldModels(), $clean[0]['data'], $skip) as $expected) {
            $this->assertStringContainsString($expected, $html, "O componente [$type] não mostra «{$expected}».");
        }

        $this->assertSafe($type, $html);
    }

    private function assertSafe(string $type, string $html): void
    {
        $this->assertStringContainsString('data-block-type="'.$type.'"', $html, "O componente [$type] não foi desenhado.");
        foreach (['<script', 'javascript:', 'onerror'] as $unsafe) {
            $this->assertStringNotContainsStringIgnoringCase($unsafe, $html, "O componente [$type] deixa passar «{$unsafe}».");
        }
    }

    /**
     * @param  list<Field>  $fields
     * @param  list<string>  $skip
     * @return list<string>
     */
    private function expectedTexts(array $fields, array $data, array $skip = []): array
    {
        $texts = [];

        foreach ($fields as $field) {
            $value = $data[$field->handle] ?? null;
            if ($value === null || $value === '' || $value === [] || in_array($field->handle, $skip, true)) {
                continue;
            }

            if (in_array($field->type, ['text', 'textarea'], true)) {
                $texts[] = e($value);
            } elseif ($field->type === 'richtext') {
                $texts[] = $value;
            } elseif ($field->type === 'link') {
                $texts[] = 'href="'.e($value).'"';
            } elseif ($field->type === 'media') {
                $texts[] = 'src="'.e($this->mediaFor($field)->url()).'"';
            } elseif ($field->type === 'repeater') {
                foreach ($value as $item) {
                    array_push($texts, ...$this->expectedTexts(FieldTypes::subFields($field), $item, $skip));
                }
            }
        }

        return $texts;
    }

    /** The file a media field gets in the tests: the video where only videos are accepted, the image everywhere else. */
    private function mediaFor(Field $field): Media
    {
        return $field->option('accept') === 'video' ? $this->video : $this->media;
    }

    /**
     * Where each link field sits in the data filled by hostile(): "button_url", "cards.0.link".
     *
     * @param  list<Field>  $fields
     * @return list<string>
     */
    private function linkPaths(array $fields, string $prefix = ''): array
    {
        $paths = [];

        foreach ($fields as $field) {
            if ($field->type === 'link') {
                $paths[] = $prefix.$field->handle;
            } elseif ($field->type === 'repeater') {
                array_push($paths, ...$this->linkPaths(FieldTypes::subFields($field), $prefix.$field->handle.'.0.'));
            }
        }

        return $paths;
    }
}
