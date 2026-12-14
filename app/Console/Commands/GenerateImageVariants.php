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
 * With --all, it makes them again for every image (after changing cms.media.image_widths).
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

        [$made, $failed] = [0, 0];
        Media::query()
            ->whereIn('mime_type', ImageVariants::SOURCE_TYPES)
            ->whereNull('file_deleted_at')
            ->chunkById(50, function ($files) use ($variants, &$made, &$failed) {
                foreach ($files as $media) {
                    if (! $this->option('all') && ImageVariants::paths($media) !== []) {
                        continue;
                    }

                    try {
                        $variants->generate($media);
                        $made++;
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->warn("{$media->filename}: {$exception->getMessage()}");
                    }
                }
            });

        $this->info("Cópias feitas para {$made} imagens.".($failed ? " Falharam {$failed}." : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
