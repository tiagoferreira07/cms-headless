<?php

namespace App\Fields;

use App\Models\ContentCollection;
use App\Models\Entry;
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

        $validator->after(function ($v) use ($fields, $collection, $data, $ignore) {
            foreach ($fields->where('is_unique', true) as $field) {
                $value = $data[$field->handle] ?? null;
                if ($value === null || $value === '' || is_array($value)) {
                    continue;
                }
                $taken = $collection->entries()
                    ->where('data->'.$field->handle, $value)
                    ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->getKey()))
                    ->exists();
                if ($taken) {
                    $v->errors()->add('data.'.$field->handle, "Este valor de «{$field->label}» já está a ser usado noutro registo.");
                }
            }
        });

        $validator->validate();

        $clean = [];
        foreach ($fields as $field) {
            $clean[$field->handle] = FieldTypes::clean($field, $data[$field->handle] ?? null, $this->html);
        }

        return $clean;
    }
}
