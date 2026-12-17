<?php

namespace App\Fields;

use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Field;
use App\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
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

    /**
     * What a media field's "accept" option may be: the kind of file editors can choose (checked by AcceptedMedia).
     * "any", the default, takes every file of the library.
     */
    public const MEDIA_ACCEPT = ['image', 'video', 'any'];

    /** A link on the site: a full http(s) URL, an internal path (/contactos), an anchor, mailto: or tel:. */
    public const LINK_PATTERN = '/^(https?:\/\/[^\s]+|\/(?![\/\\\\])[^\s]*|#[^\s]*|mailto:[^\s]+|tel:[+0-9 ()-]+)\z/i';

    /** Whether a value is a link the site may show (see LINK_PATTERN). */
    public static function isSafeLink(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 2048 && preg_match(self::LINK_PATTERN, $value) === 1;
    }

    /** Rules for the field's options, keyed relative to "options". */
    public static function optionRules(string $type): array
    {
        return match ($type) {
            'text', 'textarea' => ['max' => ['sometimes', 'integer', 'min:1', 'max:100000']],
            'number' => ['min' => ['sometimes', 'numeric'], 'max' => ['sometimes', 'numeric'], 'integer' => ['sometimes', 'boolean']],
            'select' => ['choices' => ['required', 'array', 'min:1'], 'choices.*' => ['string', 'max:255'], 'multiple' => ['sometimes', 'boolean']],
            'media' => ['multiple' => ['sometimes', 'boolean'], 'accept' => ['sometimes', Rule::in(self::MEDIA_ACCEPT)]],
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
            'link' => [$key => ['string', 'max:2048', 'regex:'.self::LINK_PATTERN]],
            'color' => [$key => ['string', 'regex:/^#[0-9a-fA-F]{6}\z/']],
            'select' => $multiple
                ? [$key => ['array'], "$key.*" => [Rule::in($field->option('choices', []))]]
                : [$key => [Rule::in($field->option('choices', []))]],
            'media' => self::listOrOne($key, $multiple, array_values(array_filter([
                'uuid',
                Rule::exists('media', 'id')->where('site_id', $siteId)->whereNull('deleted_at'),
                in_array($field->option('accept'), ['image', 'video'], true) ? new AcceptedMedia($siteId, $field->option('accept')) : null,
            ]))),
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
        // '' is "no value", as the API already makes it (ConvertEmptyStringsToNull): a seeder or a client's code that
        // saves '' then compares equal to what the editor sends back, and no empty draft is left behind.
        if ($value === null || $value === '') {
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

    /**
     * The data without references to files and entries that were deleted (they are in the trash):
     * a single value becomes null and a list loses the id. Content that used a file deleted with
     * "Apagar mesmo assim", or an entry that was deleted, can then be saved again, and the reference
     * simply stops showing, as the warning said. References to another site are left in, so they still fail validation.
     *
     * @param  iterable<Field>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutMissingReferences(iterable $fields, array $data, string $siteId): array
    {
        $ids = ['media' => [], 'relation' => []];
        self::collectReferences($fields, $data, $ids);
        if ($ids['media'] === [] && $ids['relation'] === []) {
            return $data;
        }

        $gone = [
            'media' => self::goneIds(Media::class, $ids['media'], $siteId),
            'relation' => self::goneIds(Entry::class, $ids['relation'], $siteId),
        ];

        return self::dropReferences($fields, $data, $gone);
    }

    /**
     * The data without the given ids in its fields of one type ("media" or "relation"), also inside repeaters:
     * a single value becomes null and a list loses the id. For an entry deleted for good (App\Actions\PurgeTrashed).
     *
     * @param  iterable<Field>  $fields
     * @param  array<string, mixed>  $data
     * @param  'media'|'relation'  $type
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    public static function withoutIds(iterable $fields, array $data, string $type, array $ids): array
    {
        $gone = ['media' => [], 'relation' => []];
        $gone[$type] = array_fill_keys($ids, true);

        return self::dropReferences($fields, $data, $gone);
    }

    /**
     * @param  iterable<Field>  $fields
     * @param  array<string, mixed>  $data
     * @param  array{media: list<string>, relation: list<string>}  $ids
     */
    private static function collectReferences(iterable $fields, array $data, array &$ids): void
    {
        foreach ($fields as $field) {
            $value = $data[$field->handle] ?? null;
            if (in_array($field->type, ['media', 'relation'], true)) {
                foreach (is_array($value) ? $value : [$value] as $id) {
                    if (is_string($id) && Str::isUuid($id)) {
                        $ids[$field->type][] = $id;
                    }
                }
            } elseif ($field->type === 'repeater' && is_array($value)) {
                foreach ($value as $item) {
                    if (is_array($item)) {
                        self::collectReferences(self::subFields($field), $item, $ids);
                    }
                }
            }
        }
    }

    /**
     * The ids, among those given, of rows of the site that are in the trash. Ids of another site, or that
     * never existed, are not among them: validation refuses those with a clear error.
     * (cms:media-purge keeps the row of a file that content still names, so its id stays known.)
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $ids
     * @return array<string, true>
     */
    private static function goneIds(string $model, array $ids, string $siteId): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $trashed = $model::onlyTrashed()->where('site_id', $siteId)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return array_fill_keys($trashed, true);
    }

    /**
     * @param  iterable<Field>  $fields
     * @param  array<string, mixed>  $data
     * @param  array{media: array<string, true>, relation: array<string, true>}  $gone
     * @return array<string, mixed>
     */
    private static function dropReferences(iterable $fields, array $data, array $gone): array
    {
        foreach ($fields as $field) {
            if (! array_key_exists($field->handle, $data)) {
                continue;
            }
            $value = $data[$field->handle];
            if (in_array($field->type, ['media', 'relation'], true)) {
                $isGone = fn (mixed $id) => is_string($id) && isset($gone[$field->type][$id]);
                if (is_array($value)) {
                    $data[$field->handle] = array_values(array_filter($value, fn (mixed $id) => ! $isGone($id)));
                } elseif ($isGone($value)) {
                    $data[$field->handle] = null;
                }
            } elseif ($field->type === 'repeater' && is_array($value)) {
                $data[$field->handle] = array_map(
                    fn (mixed $item) => is_array($item) ? self::dropReferences(self::subFields($field), $item, $gone) : $item,
                    $value,
                );
            }
        }

        return $data;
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
