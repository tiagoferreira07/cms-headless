<?php

namespace App\Console\Commands;

use App\Actions\PurgeTrashed;
use App\Models\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Empties the media trash: files deleted in the admin more than --days ago (cms.media.trash_days, 30) leave the
 * disk and the database, as "Apagar de vez" in the trash does. Until then they can be restored from the trash.
 * Scheduled daily in routes/console.php.
 *
 * A file deleted with "Apagar mesmo assim" may still be named by a page, an entry (also one in the trash, which can
 * be restored) or the settings. Its file leaves the disk, but its row stays, out of the trash (file_deleted_at), so
 * that content still knows the id was a deleted file: saving it again drops the reference instead of failing
 * (FieldTypes::withoutMissingReferences). Every run looks at those rows again and deletes the ones nothing names
 * any more (PurgeTrashed::media).
 */
#[Signature('cms:media-purge {--days= : Apagar os ficheiros que estão no caixote há mais de N dias (por omissão, 30)}')]
#[Description('Delete from the disk and the database the media files that have been in the trash for more than 30 days')]
class PurgeTrashedMedia extends Command
{
    public function handle(PurgeTrashed $purge): int
    {
        $days = filter_var($this->option('days') ?? config('cms.media.trash_days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($days === false) {
            $this->error('--days tem de ser um número inteiro (0 ou mais).');

            return self::INVALID;
        }

        $count = 0;
        $kept = 0;
        Media::onlyTrashed()
            ->where(fn ($query) => $query->where('deleted_at', '<', now()->subDays($days))->orWhereNotNull('file_deleted_at'))
            ->chunkById(100, function ($media) use (&$count, &$kept, $purge) {
                foreach ($media as $file) {
                    if ($purge->media($file)) {
                        $count++;
                    } else {
                        $kept++;
                    }
                }
            });

        $this->info("Apagados {$count} ficheiros do caixote.");
        if ($kept > 0) {
            $this->line("{$kept} continuam nomeados numa página, num registo ou nas Definições: já não estão no disco nem no caixote, e a base de dados guarda-os até deixarem de ser nomeados.");
        }

        return self::SUCCESS;
    }
}
