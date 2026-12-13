<?php

namespace App\Fields;

use App\Models\ContentCollection;
use App\Models\Field;
use Illuminate\Validation\Rule;

/**
 * Every field type the collection builder offers, with:
 *  - the rules that check an entry's value for that field (valueRules)
 *  - the rules that check the field's own options when it is defined (optionRules)
 *  - how a valid value is cleaned before it is stored (clean)
 *
 * Adding a type: add it to TYPES and to the three match blocks.
 */
final class FieldTypes
{
    public const TYPES = [
        'text', 'textarea', 'richtext', 'number', 'boolean', 'date', 'datetime',
        'email', 'url', 'link', 'color', 'select', 'media', 'relation', 'json', 'blocks', 'repeater',
    ];

    /** Types a repeater's sub-fields may use (no nested lists of blocks or repeaters). */
    public const REPEATER_ITEM_TYPES = [
        'text', 'textarea', 'richtext', 'number', 'boolean', 'date', 'datetime',
        'email', 'url', 'link', 'color', 'select', 'media', 'relation',
    ];

    /** Rules for the field's options, keyed relative to "options". */
    public static function optionRules(string $type): array
    {
        return match ($type) {
            'text', 'textarea' => ['max' => ['sometimes', 'integer', 'min:1', 'max:100000']],
            'number' => ['min' => ['sometimes', 'numeric'], 'max' => ['sometimes', 'numeric'], 'integer' => ['sometimes', 'boolean']],
            'select' => ['choices' => ['required', 'array', 'min:1'], 'choices.*' => ['string', 'max:255'], 'multiple' => ['sometimes', 'boolean']],
            'media' => ['multiple' => ['sometimes', 'boolean'], 'accept' => ['sometimes', Rule::in(['image', 'any'])]],
            'relation' => ['collection' => ['required', 'string'], 'multiple' => ['sometimes', 'boolean']],
            'blocks' => ['blocks' => ['sometimes', 'array'], 'blocks.*' => ['string', 'max:50']],
            'repeater' => [
                'fields' => ['required', 'array', 'min:1', 'max:20'],
                'fields.*.handle' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*\z/', 'distinct'],
                'fields.*.label' => ['required', 'string', 'max:100'],
                'fields.*.type' => ['required', Rule::in(self::REPEATER_ITEM_TYPES)],
                'fields.*.is_required' => ['sometimes', 'boolean'],
                'fields.*.options' => ['sometimes', 'array'],
                'min' => ['sometimes', 'integer', 'min:0'],
                'max' => ['sometimes', 'integer', 'min:1', 'max:200'],
                'item_label' => ['sometimes', 'string', 'max:50'],
            ],
            default => [],
        };
    }

    /**
     * Rules for one field's value, keyed by "<prefix><handle>" (and "<prefix><handle>.*" for lists).
     * The prefix is "data." for an entry and "blocks.<n>.data." for a block of a page.
     */
    public static function valueRules(Field $field, ContentCollection $collection, string $prefix = 'data.'): array
    {
        $key = $prefix.$field->handle;
        $presence = $field->is_required ? 'required' : 'nullable';
        $multiple = (bool) $field->option('multiple', false);
        $siteId = $collection->site_id;

        $rules = match ($field->type) {
            'text' => [$key => ['string', 'max:'.$field->option('max', 255)]],
            'textarea' => [$key => ['string', 'max:'.$field->option('max', 10000)]],
            'richtext' => [$key => ['string', 'max:200000']],
            'number' => [$key => array_values(array_filter([
                $field->option('integer') ? 'integer' : 'numeric',
                $field->option('min') !== null ? 'min:'.$field->option('min') : null,
                $field->option('max') !== null ? 'max:'.$field->option('max') : null,
            ]))],
            'boolean' => [$key => ['boolean']],
            'date' => [$key => ['date_format:Y-m-d']],
            'datetime' => [$key => ['date']],
            'email' => [$key => ['string', 'email:rfc', 'max:255']],
            'url' => [$key => ['string', 'url:http,https', 'max:2048']],
            // A link on the site: a full http(s) URL, an internal path (/contactos), an anchor, mailto: or tel:.
            'link' => [$key => ['string', 'max:2048', 'regex:/^(https?:\/\/[^\s]+|\/(?![\/\\\\])[^\s]*|#[^\s]*|mailto:[^\s]+|tel:[+0-9 ()-]+)\z/i']],
            'color' => [$key => ['string', 'regex:/^#[0-9a-fA-F]{6}\z/']],
            'select' => $multiple
                ? [$key => ['array'], "$key.*" => [Rule::in($field->option('choices', []))]]
                : [$key => [Rule::in($field->option('choices', []))]],
            'media' => self::listOrOne($key, $multiple, ['uuid', Rule::exists('media', 'id')->where('site_id', $siteId)->whereNull('deleted_at')]),
            'relation' => self::listOrOne($key, $multiple, ['uuid', Rule::exists('entries', 'id')
                ->where('site_id', $siteId)
                ->where('collection_id', self::relatedCollectionId($field, $collection))
                ->whereNull('deleted_at')]),
            'json' => [$key => ['array']],
            'blocks' => [
                $key => ['array', 'max:200'],
                "$key.*" => ['array:type,data'],
                "$key.*.type" => array_values(array_filter(['required', 'string', 'max:50',
                    $field->option('blocks') ? Rule::in($field->option('blocks')) : null])),
                "$key.*.data" => ['present', 'array'],
            ],
            'repeater' => self::repeaterRules($field, $collection, $key),
        };

        array_unshift($rules[$key], $presence);

        return $rules;
    }

    /** Turn a valid value into what is stored. */
    public static function clean(Field $field, mixed $value, HtmlCleaner $html): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($field->type) {
            'richtext' => $html->clean($value),
            'number' => $field->option('integer') ? (int) $value : $value + 0,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'color' => strtolower($value),
            'blocks' => $html->cleanStrings($value),
            'repeater' => array_values(array_map(fn (array $item) => self::cleanItem(self::subFields($field), $item, $html), $value)),
            'media', 'relation', 'select' => $field->option('multiple') ? array_values((array) $value) : $value,
            default => $value,
        };
    }

    /** The id of the collection a relation field points to (same site only), or '' when it does not exist. */
    public static function relatedCollectionId(Field $field, ContentCollection $collection): string
    {
        return (string) ContentCollection::where('site_id', $collection->site_id)
            ->where('handle', $field->option('collection'))
            ->value('id');
    }

    /**
     * The sub-fields of a repeater, as unsaved Field models built from options.fields.
     *
     * @return list<Field>
     */
    public static function subFields(Field $field): array
    {
        return array_map(
            fn (array $definition) => new Field($definition + ['options' => []]),
            array_values($field->option('fields', [])),
        );
    }

    /**
     * Clean one object of field values (an item of a repeater, or the data of a block), dropping unknown keys.
     *
     * @param  iterable<Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function cleanItem(iterable $fields, array $values, HtmlCleaner $html): array
    {
        $clean = [];
        foreach ($fields as $field) {
            $clean[$field->handle] = self::clean($field, $values[$field->handle] ?? null, $html);
        }

        return $clean;
    }

    private static function repeaterRules(Field $field, ContentCollection $collection, string $key): array
    {
        $rules = [$key => array_values(array_filter([
            'array',
            'list',
            $field->option('min') !== null ? 'min:'.$field->option('min') : null,
            'max:'.$field->option('max', 200),
        ])), "$key.*" => ['array']];

        foreach (self::subFields($field) as $subField) {
            $rules += self::valueRules($subField, $collection, "$key.*.");
        }

        return $rules;
    }

    private static function listOrOne(string $key, bool $multiple, array $itemRules): array
    {
        return $multiple
            ? [$key => ['array'], "$key.*" => array_merge(['distinct'], $itemRules)]
            : [$key => $itemRules];
    }
}
