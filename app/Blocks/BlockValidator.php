<?php

namespace App\Blocks;

use App\Fields\FieldTypes;
use App\Fields\HtmlCleaner;
use App\Models\ContentCollection;
use App\Models\Site;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks a page's list of blocks against the registry and returns it cleaned:
 * unknown keys are dropped, rich text is sanitised, and each block gets an id if it has none.
 *
 * Errors are keyed like the input: "blocks.2.data.title", "blocks.3.data.cards.0.title".
 */
final class BlockValidator
{
    public const MAX_BLOCKS = 100;

    public function __construct(private BlockRegistry $registry, private HtmlCleaner $html) {}

    /**
     * @param  array<int, mixed>  $blocks
     * @return list<array{id: string, type: string, data: array<string, mixed>, hidden: bool}>
     *
     * @throws ValidationException
     */
    public function validate(Site $site, array $blocks, string $key = 'blocks'): array
    {
        // Field rules need a collection for the site (media and relations must belong to it).
        $scope = (new ContentCollection)->forceFill(['site_id' => $site->id]);

        $rules = [
            $key => ['present', 'array', 'list', 'max:'.self::MAX_BLOCKS],
            "$key.*" => ['array'],
            "$key.*.id" => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+\z/', 'distinct'],
            "$key.*.type" => ['required', 'string', Rule::in($this->registry->types())],
            "$key.*.data" => ['present', 'array'],
            "$key.*.hidden" => ['sometimes', 'boolean'],
        ];
        $attributes = [];

        foreach ($blocks as $i => $block) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            if (! is_string($type) || ! $this->registry->has($type)) {
                continue;
            }
            if (is_array($block['data'] ?? null)) {
                $blocks[$i]['data'] = FieldTypes::withoutMissingReferences($this->registry->get($type)->fieldModels(), $block['data'], (string) $site->id);
            }
            foreach ($this->registry->get($type)->fieldModels() as $field) {
                $rules += FieldTypes::valueRules($field, $scope, "$key.$i.data.");
                $attributes["$key.$i.data.{$field->handle}"] = $field->label;
            }
        }

        Validator::make([$key => $blocks], $rules, [], $attributes)->validate();

        return array_map(fn (array $block) => [
            'id' => $block['id'] ?? Str::lower(Str::random(10)),
            'type' => $block['type'],
            'data' => FieldTypes::cleanItem($this->registry->get($block['type'])->fieldModels(), $block['data'], $this->html),
            'hidden' => (bool) ($block['hidden'] ?? false),
        ], array_values($blocks));
    }
}
