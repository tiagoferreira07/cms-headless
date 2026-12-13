<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Deletes the failed sign-ins (auth.failed) of the activity log older than --days. They keep the email that
 * was tried, which may be someone's personal data, so they are kept only as long as they help to spot an
 * attack. The rest of the log stays. Scheduled daily in routes/console.php.
 */
#[Signature('cms:activity-purge {--days=90 : Apagar as tentativas de entrada falhadas com mais de N dias}')]
#[Description('Delete from the activity log the failed sign-ins older than 90 days')]
class PurgeFailedSignIns extends Command
{
    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($days === false) {
            $this->error('--days tem de ser um número inteiro (0 ou mais).');

            return self::INVALID;
        }

        $count = ActivityLog::query()
            ->where('action', 'auth.failed')
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Apagadas {$count} tentativas de entrada falhadas do histórico.");

        return self::SUCCESS;
    }
}
