<?php

namespace App\Fields;

use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Field;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Checks an entry's data against its collection's fields and returns the cleaned data.
 * Keys that are not fields of the collection are dropped.
 */
final class EntryDataValidator
{
    public function __construct(private HtmlCleaner $html) {}

    /** @throws ValidationException */
    public function validate(ContentCollection $collection, array $data, ?Entry $ignore = null): array
    {
        $fields = $collection->fields;
        $data = FieldTypes::withoutMissingReferences($fields, $data, (string) $collection->site_id);

        $rules = [];
        foreach ($fields as $field) {
            $rules += FieldTypes::valueRules($field, $collection);
        }

        $validator = Validator::make(['data' => $data], $rules, [], $fields->mapWithKeys(
            fn ($f) => ['data.'.$f->handle => $f->label]
        )->all());

        $validator->after(function ($v) use ($collection, $data, $ignore) {
            foreach ($this->takenUniqueFields($collection, $data, $ignore) as $field) {
                $v->errors()->add('data.'.$field->handle, "Este valor de «{$field->label}» já está a ser usado noutro registo.");
            }
        });

        $validator->validate();

        $clean = [];
        foreach ($fields as $field) {
            $clean[$field->handle] = FieldTypes::clean($field, $data[$field->handle] ?? null, $this->html);
        }

        return $clean;
    }

    /**
     * The fields marked "Valor único na coleção" whose value in $data another entry of the collection already has.
     * Entries in the trash do not count: restoring one checks this again (App\Actions\RestoreTrashed).
     *
     * @param  array<string, mixed>  $data
     * @return list<Field>
     */
    public function takenUniqueFields(ContentCollection $collection, array $data, ?Entry $ignore = null): array
    {
        $taken = [];
        foreach ($collection->fields->where('is_unique', true) as $field) {
            $value = $data[$field->handle] ?? null;
            if ($value === null || $value === '' || is_array($value)) {
                continue;
            }
            $exists = $collection->entries()
                ->where('data->'.$field->handle, $value)
                ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->getKey()))
                ->exists();
            if ($exists) {
                $taken[] = $field;
            }
        }

        return $taken;
    }
}
