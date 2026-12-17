<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Support\ImageVariants;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Makes the smaller copies of the images that do not have them yet: files uploaded before B11, or the ones that
 * were too big for PHP's memory at upload (then run it with `php -d memory_limit=1G artisan cms:media-variants`).
 * Images no wider or taller than the smallest copy are skipped. With --all, it makes them again for every image
 * (after changing cms.media.image_widths). Only images that got copies count as made; when some could not get
 * them (memory, no exif for a JPEG, the disk), it ends with code 1 and the log says why.
 */
#[Signature('cms:media-variants {--all : Fazer as cópias outra vez, também nas imagens que já as têm}')]
#[Description('Make the smaller copies (srcset) of the JPEG, PNG and WebP images that do not have them')]
class GenerateImageVariants extends Command
{
    public function handle(ImageVariants $variants): int
    {
        if (! ImageVariants::available()) {
            $this->error('Este PHP não tem a extensão GD com WebP: as imagens ficam no tamanho original.');

            return self::FAILURE;
        }

        $smallest = min(array_map('intval', config('cms.media.image_widths', [])) ?: [0]);
        [$made, $none, $failed] = [0, 0, 0];
        // Files in the trash too: they get their copies before someone restores them.
        Media::withTrashed()
            ->whereIn('mime_type', ImageVariants::SOURCE_TYPES)
            ->whereNull('file_deleted_at')
            ->chunkById(50, function ($files) use ($variants, $smallest, &$made, &$none, &$failed) {
                foreach ($files as $media) {
                    if (! $this->option('all')) {
                        $narrow = $media->width !== null && $media->height !== null && max($media->width, $media->height) <= $smallest;
                        if (ImageVariants::paths($media) !== [] || $narrow) {
                            continue;
                        }
                    }

                    try {
                        $copies = $variants->generate($media);
                    } catch (Throwable $exception) {
                        report($exception);
                        $copies = null;
                    }

                    if ($copies === null) {
                        $failed++;
                        $this->warn("{$media->filename}: ficou sem cópias (o motivo está no log: se for a memória do PHP, corra com php -d memory_limit=1G).");
                    } elseif ($copies === []) {
                        $none++;
                    } else {
                        $made++;
                    }
                }
            });

        $this->info("Cópias feitas para {$made} imagens.".($none ? " {$none} não precisam (são pequenas ou não se conseguem ler)." : '').($failed ? " Falharam {$failed}." : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
