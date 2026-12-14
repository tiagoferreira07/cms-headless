<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /** The videos a media field with accept "video" takes: the ones every browser plays in <video>. */
    public const VIDEO_MIME_TYPES = ['video/mp4', 'video/webm'];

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

    /**
     * Files of one kind: "image" (any image/*), "video" (MP4 or WebM) or "other" (anything that is not an image).
     *
     * @param  'image'|'video'|'other'  $kind
     */
    public function scopeOfKind(Builder $query, string $kind): void
    {
        match ($kind) {
            'image' => $query->where('mime_type', 'like', 'image/%'),
            'video' => $query->whereIn('mime_type', self::VIDEO_MIME_TYPES),
            'other' => $query->where('mime_type', 'not like', 'image/%'),
        };
    }

    /** Whether a file of this MIME type is of the kind ("image" or "video") a media field accepts, as scopeOfKind(). */
    public static function mimeTypeIsOfKind(?string $mimeType, string $kind): bool
    {
        return match ($kind) {
            'image' => str_starts_with((string) $mimeType, 'image/'),
            'video' => in_array($mimeType, self::VIDEO_MIME_TYPES, true),
            default => true,
        };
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
