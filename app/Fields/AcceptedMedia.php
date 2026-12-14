<?php

namespace App\Fields;

use App\Models\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * A media field's "accept" option, checked on the server: with "image" the file chosen must be an image,
 * with "video" an MP4 or WebM video (Media::VIDEO_MIME_TYPES). Used by FieldTypes::valueRules(), so it applies
 * to entries, blocks (also inside repeaters) and the site settings alike.
 *
 * Ids that are not uuids, or not files of the site, pass here: the "uuid" and "exists" rules next to it refuse those.
 */
final class AcceptedMedia implements ValidationRule
{
    /** @param  'image'|'video'  $accept */
    public function __construct(private ?string $siteId, private string $accept) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Str::isUuid($value)) {
            return;
        }

        $media = Media::query()->where('site_id', $this->siteId)->whereKey($value)->first(['id', 'mime_type']);
        if ($media === null || Media::mimeTypeIsOfKind($media->mime_type, $this->accept)) {
            return;
        }

        $fail($this->accept === 'video' ? 'Escolha um vídeo MP4 ou WebM.' : 'Escolha uma imagem.');
    }
}
