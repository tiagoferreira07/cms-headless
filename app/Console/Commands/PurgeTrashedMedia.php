<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Support\MediaUsage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Empties the media trash: files deleted in the admin more than --days ago leave the disk and the database.
 * Until then they can still be brought back from the database. Scheduled daily in routes/console.php.
 *
 * A file deleted with "Apagar mesmo assim" may still be named by a page, an entry or the settings.
 * Its row then stays in the trash (the file itself leaves the disk), so that content still knows the id
 * was a deleted file: saving it again drops the reference instead of failing (FieldTypes::withoutMissingReferences).
 */
#[Signature('cms:media-purge {--days=30 : Apagar os ficheiros que estão no caixote há mais de N dias}')]
#[Description('Delete from the disk and the database the media files that have been in the trash for more than 30 days')]
class PurgeTrashedMedia extends Command
{
    public function handle(MediaUsage $usage): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($days === false) {
            $this->error('--days tem de ser um número inteiro (0 ou mais).');

            return self::INVALID;
        }

        $count = 0;
        $kept = 0;
        Media::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->chunkById(100, function ($media) use (&$count, &$kept, $usage) {
                foreach ($media as $file) {
                    Storage::disk($file->disk)->delete($file->path);
                    if ($file->site === null || $usage->of($file->site, $file) === []) {
                        $file->forceDelete();
                        $count++;
                    } else {
                        $kept++;
                    }
                }
            });

        $this->info("Apagados {$count} ficheiros do caixote.");
        if ($kept > 0) {
            $this->line("{$kept} continuam nomeados numa página, num registo ou nas Definições: saíram do disco e ficam no caixote até deixarem de ser usados.");
        }

        return self::SUCCESS;
    }
}
