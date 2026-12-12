<?php

namespace App\Blocks;

use App\Models\Field;
use App\Models\Site;

/**
 * A component a page is built from. Each component is this class (its fields)
 * plus a Blade view in resources/views/blocks/<type>.blade.php (how it looks).
 *
 * Adding a component for a client: create app/Blocks/XyzBlock.php extending this class
 * and its view. The registry finds it on its own; the admin builds its form from fields().
 */
abstract class Block
{
    /** Identifier stored in pages.blocks[].type, e.g. "hero". Lowercase, dashes allowed. */
    abstract public function type(): string;

    /** Name shown in the admin, e.g. "Herói". */
    abstract public function name(): string;

    /**
     * The block's fields, with the same shape and types as collection fields (App\Fields\FieldTypes).
     *
     * @return list<array{handle: string, label: string, type: string, is_required?: bool, options?: array<string, mixed>}>
     */
    abstract public function fields(): array;

    public function category(): string
    {
        return 'Conteúdo';
    }

    /** Position in the admin catalogue (lower comes first). */
    public function position(): int
    {
        return 100;
    }

    /** Icon name for the admin catalogue. */
    public function icon(): string
    {
        return $this->type();
    }

    public function description(): string
    {
        return '';
    }

    public function view(): string
    {
        return 'blocks.'.$this->type();
    }

    /**
     * Example data, used when the block is added in the editor and in tests that render every block.
     *
     * @return array<string, mixed>
     */
    public function example(): array
    {
        return [];
    }

    /**
     * Extra variables for the view, computed from the block's (resolved) data.
     * Override to load things the view needs, such as entries of a collection.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(array $data, Site $site, bool $preview): array
    {
        return [];
    }

    /** @return list<Field> */
    public function fieldModels(): array
    {
        return array_map(
            fn (array $definition) => new Field($definition + ['is_required' => false, 'options' => []]),
            $this->fields(),
        );
    }

    /** What GET /api/admin/blocks returns for this block. */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
            'name' => $this->name(),
            'category' => $this->category(),
            'icon' => $this->icon(),
            'description' => $this->description(),
            'fields' => array_map(fn (array $field) => [
                'handle' => $field['handle'],
                'label' => $field['label'],
                'type' => $field['type'],
                'is_required' => $field['is_required'] ?? false,
                'options' => (object) ($field['options'] ?? []),
            ], $this->fields()),
            'example' => (object) $this->example(),
        ];
    }
}
