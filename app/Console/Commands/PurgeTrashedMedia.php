<?php

namespace App\Console\Commands;

use App\Models\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Empties the media trash: files deleted in the admin more than --days ago leave the disk and the database.
 * Until then they can still be brought back from the database. Scheduled daily in routes/console.php.
 */
#[Signature('cms:media-purge {--days=30 : Apagar os ficheiros que estão no caixote há mais de N dias}')]
#[Description('Delete from the disk and the database the media files that have been in the trash for more than 30 days')]
class PurgeTrashedMedia extends Command
{
    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($days === false) {
            $this->error('--days tem de ser um número inteiro (0 ou mais).');

            return self::INVALID;
        }

        $count = 0;
        Media::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->chunkById(100, function ($media) use (&$count) {
                foreach ($media as $file) {
                    Storage::disk($file->disk)->delete($file->path);
                    $file->forceDelete();
                    $count++;
                }
            });

        $this->info("Apagados {$count} ficheiros do caixote.");

        return self::SUCCESS;
    }
}
