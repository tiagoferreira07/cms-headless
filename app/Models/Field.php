<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Field extends Model
{
    protected $fillable = ['handle', 'label', 'type', 'options', 'is_required', 'is_unique', 'sort_order'];

    protected $attributes = ['options' => '{}'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'is_unique' => 'boolean', 'sort_order' => 'integer'];
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(ContentCollection::class, 'collection_id');
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return data_get($this->options, $key, $default);
    }
}
