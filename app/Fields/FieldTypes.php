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
        'email', 'url', 'select', 'media', 'relation', 'json', 'blocks',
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
            default => [],
        };
    }

    /**
     * Rules for one field's value, keyed by "data.<handle>" (and "data.<handle>.*" for lists).
     */
    public static function valueRules(Field $field, ContentCollection $collection): array
    {
        $key = 'data.'.$field->handle;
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
            'blocks' => $html->cleanStrings($value),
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

    private static function listOrOne(string $key, bool $multiple, array $itemRules): array
    {
        return $multiple
            ? [$key => ['array'], "$key.*" => array_merge(['distinct'], $itemRules)]
            : [$key => $itemRules];
    }
}
