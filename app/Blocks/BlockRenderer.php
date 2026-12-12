<?php

namespace App\Blocks;

use App\Fields\FieldTypes;
use App\Models\Field;
use App\Models\Media;
use App\Models\Site;

/**
 * Turns a page's blocks into HTML with the blocks' Blade views. Used by the public site
 * and by the live preview, so the editor shows exactly what visitors will see.
 *
 * Each block is wrapped in <div data-block-id="…" data-block-type="…">, which the editor
 * uses to find and select blocks inside the preview. Hidden blocks are left out.
 * Media ids in the data become media objects ({id, url, alt, width, height…}).
 */
final class BlockRenderer
{
    public function __construct(private BlockRegistry $registry) {}

    /** @param  array<int, array{id: string, type: string, data: array<string, mixed>, hidden?: bool}>  $blocks */
    public function render(Site $site, array $blocks, bool $preview = false): string
    {
        $blocks = array_values(array_filter(
            $blocks,
            fn (array $block) => ! ($block['hidden'] ?? false) && $this->registry->has($block['type']),
        ));

        $media = $this->loadMedia($site, $blocks);
        $html = '';

        foreach ($blocks as $block) {
            $definition = $this->registry->get($block['type']);
            $data = $this->resolveMedia($definition->fieldModels(), $block['data'], $media);

            $html .= sprintf(
                '<div data-block-id="%s" data-block-type="%s">%s</div>',
                e($block['id']),
                e($block['type']),
                view($definition->view(), [
                    'block' => $block,
                    'data' => $data,
                    'site' => $site,
                    'preview' => $preview,
                    ...$definition->viewData($data, $site, $preview),
                ])->render(),
            )."\n";
        }

        return $html;
    }

    /** @return array<string, Media> */
    private function loadMedia(Site $site, array $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            $this->collectMediaIds($this->registry->get($block['type'])->fieldModels(), $block['data'], $ids);
        }

        return $ids ? Media::where('site_id', $site->id)->whereIn('id', array_unique($ids))->get()->keyBy('id')->all() : [];
    }

    /** @param  list<Field>  $fields */
    private function collectMediaIds(array $fields, array $data, array &$ids): void
    {
        foreach ($fields as $field) {
            $value = $data[$field->handle] ?? null;
            if ($field->type === 'media') {
                array_push($ids, ...array_filter((array) $value, 'is_string'));
            } elseif ($field->type === 'repeater' && is_array($value)) {
                foreach ($value as $item) {
                    $this->collectMediaIds(FieldTypes::subFields($field), (array) $item, $ids);
                }
            }
        }
    }

    /**
     * @param  list<Field>  $fields
     * @param  array<string, Media>  $media
     */
    private function resolveMedia(array $fields, array $data, array $media): array
    {
        foreach ($fields as $field) {
            $value = $data[$field->handle] ?? null;
            $data[$field->handle] = $value; // every field is set, so views need no isset checks
            if ($field->type === 'media') {
                $toObject = fn ($id) => isset($media[$id]) ? $media[$id]->toPublicArray() : null;
                $data[$field->handle] = is_array($value)
                    ? array_values(array_filter(array_map($toObject, $value)))
                    : ($value === null ? null : $toObject($value));
            } elseif ($field->type === 'repeater' && is_array($value)) {
                $data[$field->handle] = array_map(
                    fn ($item) => $this->resolveMedia(FieldTypes::subFields($field), (array) $item, $media),
                    $value,
                );
            }
        }

        return $data;
    }
}
