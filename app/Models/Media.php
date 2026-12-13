<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * A file of the media library. Deleting it moves it to the trash (deleted_at); the file stays on the disk
 * until "Apagar de vez" or cms:media-purge. If content still names it then, the row stays with file_deleted_at
 * (out of the trash, the file gone) until that content stops naming it: see App\Actions\PurgeTrashed::media().
 */
class Media extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['alt', 'meta'];

    protected $attributes = ['meta' => '{}'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'file_deleted_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url(),
            'filename' => $this->filename,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'alt' => $this->alt,
        ];
    }
}
