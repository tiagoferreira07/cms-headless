<?php

namespace App\Support;

use App\Models\ContentCollection;
use App\Models\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies the public API's query string to an entries query.
 *
 *   filter[category]=web               equals
 *   filter[price][gte]=10              operators: eq ne gt gte lt lte contains in null
 *   filter[tags][in]=a,b
 *   sort=-published_at,title           "-" = descending
 *
 * Only system columns and the collection's own field handles are accepted,
 * so nothing from the request reaches SQL unchecked.
 */
final class EntryQuery
{
    private const SYSTEM = ['id', 'slug', 'published_at', 'created_at', 'updated_at'];

    private const OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'contains', 'in', 'null'];

    private const SQL = ['eq' => '=', 'ne' => '!=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='];

    private const NOT_FILTERABLE = ['richtext', 'json', 'blocks'];

    public function __construct(private ContentCollection $collection) {}

    public function apply(Builder $query, array $filters, ?string $sort): Builder
    {
        $fields = $this->collection->fields->keyBy('handle');

        foreach ($filters as $name => $condition) {
            $conditions = is_array($condition) ? $condition : ['eq' => $condition];
            foreach ($conditions as $op => $value) {
                $this->filter($query, (string) $name, (string) $op, $value, $fields->get($name));
            }
        }

        foreach (array_filter(explode(',', (string) $sort)) as $part) {
            $direction = str_starts_with($part, '-') ? 'desc' : 'asc';
            $name = ltrim($part, '-');
            $this->sort($query, $name, $direction, $fields->get($name));
        }

        if (! $sort) {
            $query->orderByDesc('published_at')->orderByDesc('id');
        }

        return $query;
    }

    private function filter(Builder $query, string $name, string $op, mixed $value, ?Field $field): void
    {
        $this->assertKnown($name, $field, 'filter');
        if ($field && in_array($field->type, self::NOT_FILTERABLE, true)) {
            $this->fail("filter.$name", "O campo «{$name}» não pode ser usado como filtro.");
        }
        if (! in_array($op, self::OPERATORS, true)) {
            $this->fail("filter.$name", "Operador desconhecido «{$op}». Use: ".implode(', ', self::OPERATORS).'.');
        }
        if (is_array($value)) {
            $this->fail("filter.$name", 'O valor de um filtro tem de ser texto simples.');
        }

        $column = $field ? 'data->'.$name : $name;
        $value = $this->castValue($field, $value);
        $isList = $field && $field->option('multiple');

        match (true) {
            $op === 'null' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? $query->whereNull($column) : $query->whereNotNull($column),
            $op === 'in' => $isList
                ? $query->where(fn ($q) => collect(explode(',', (string) $value))->each(fn ($v) => $q->orWhereJsonContains($column, $this->castValue($field, $v))))
                : $query->whereIn($column, array_map(fn ($v) => $this->castValue($field, $v), explode(',', (string) $value))),
            $op === 'contains' => $isList
                ? $query->whereJsonContains($column, $value)
                : $query->whereLike($column, '%'.$value.'%'),
            $isList && $op === 'eq' => $query->whereJsonContains($column, $value),
            $field?->type === 'number' => $query->whereRaw($this->numeric($name).' '.self::SQL[$op].' ?', [$value]),
            default => $query->where($column, self::SQL[$op], $value),
        };
    }

    private function sort(Builder $query, string $name, string $direction, ?Field $field): void
    {
        $this->assertKnown($name, $field, 'sort');

        if ($field?->type === 'number') {
            $query->orderByRaw($this->numeric($name).' '.$direction);
        } else {
            $query->orderBy($field ? 'data->'.$name : $name, $direction);
        }
    }

    private function castValue(?Field $field, mixed $value): mixed
    {
        return match ($field?->type) {
            'number' => is_numeric($value) ? $value + 0 : $this->fail('filter.'.$field->handle, 'Tem de ser um número.'),
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => $value,
        };
    }

    /** SQL for a number field. The handle is safe here: it matched a defined field (^[a-z][a-z0-9_]*$). */
    private function numeric(string $handle): string
    {
        return DB::connection()->getDriverName() === 'pgsql'
            ? "CAST(data->>'$handle' AS NUMERIC)"
            : "CAST(json_extract(data, '$.$handle') AS NUMERIC)";
    }

    private function assertKnown(string $name, ?Field $field, string $param): void
    {
        if (! $field && ! in_array($name, self::SYSTEM, true)) {
            $this->fail($param, "Não há nenhum campo «{$name}».");
        }
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
