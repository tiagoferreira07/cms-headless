<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A copy of the whole database in the backups folder (config cms.backup), and the old copies past keep_days deleted.
 * PostgreSQL: pg_dump in its own format (compressed; restore with pg_restore). SQLite: VACUUM INTO, gzipped.
 * Scheduled every day at 03:00 in routes/console.php. How to restore one: README.md, "Cópias de segurança".
 */
#[Signature('cms:backup {--keep-days= : Apagar as cópias com mais de N dias (por omissão, CMS_BACKUP_KEEP_DAYS)}')]
#[Description('Copy the database to the backups folder and delete the old copies')]
class BackupDatabase extends Command
{
    public function handle(): int
    {
        $keepDays = filter_var($this->option('keep-days') ?? config('cms.backup.keep_days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($keepDays === false) {
            $this->error('--keep-days tem de ser um número inteiro (1 ou mais).');

            return self::INVALID;
        }

        $connection = config('database.default');
        $settings = config("database.connections.$connection");
        $temporary = tempnam(sys_get_temp_dir(), 'cms-backup-');

        try {
            [$extension, $file] = match ($settings['driver'] ?? null) {
                'pgsql' => ['dump', $this->dumpPostgres($settings, $temporary)],
                'sqlite' => ['sqlite.gz', $this->dumpSqlite($connection, $temporary)],
                default => throw new RuntimeException("A base de dados «{$connection}» usa um motor que o cms:backup não sabe copiar."),
            };

            $disk = Storage::disk(config('cms.backup.disk'));
            $name = config('cms.backup.folder').'/'.config('app.name', 'cms').'-'.now()->format('Y-m-d-His').'.'.$extension;
            $name = preg_replace('/[^A-Za-z0-9._\/-]+/', '-', $name);
            $stream = fopen($file, 'rb');
            $disk->writeStream($name, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            foreach ([$temporary, $temporary.'.sqlite', $temporary.'.gz'] as $leftover) {
                if (is_file($leftover)) {
                    unlink($leftover);
                }
            }
        }

        $deleted = $this->deleteOldBackups($disk, $name, $keepDays);
        $this->info("Cópia gravada em {$name} (disco «".config('cms.backup.disk')."»). Apagadas {$deleted} cópias com mais de {$keepDays} dias.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $settings
     *
     * @throws RuntimeException
     */
    private function dumpPostgres(array $settings, string $file): string
    {
        $result = Process::timeout(3600)
            ->env(array_filter(['PGPASSWORD' => (string) ($settings['password'] ?? '')]))
            ->run([
                config('cms.backup.pg_dump'),
                '--format=custom', '--no-owner', '--no-privileges',
                '--host='.($settings['host'] ?? '127.0.0.1'),
                '--port='.($settings['port'] ?? 5432),
                '--username='.($settings['username'] ?? ''),
                '--dbname='.($settings['database'] ?? ''),
                '--file='.$file,
            ]);

        if (! $result->successful()) {
            throw new RuntimeException('O pg_dump falhou: '.trim($result->errorOutput() ?: $result->output()).' Confirme que o pg_dump é da mesma versão do PostgreSQL (CMS_PG_DUMP no .env).');
        }
        if (! is_file($file) || filesize($file) === 0) {
            throw new RuntimeException('O pg_dump não escreveu nada.');
        }

        return $file;
    }

    /** A consistent copy of the SQLite database (VACUUM INTO, also of an in-memory one), gzipped. */
    private function dumpSqlite(string $connection, string $temporary): string
    {
        $copy = $temporary.'.sqlite';
        DB::connection($connection)->statement('VACUUM INTO ?', [$copy]);

        $gzipped = $temporary.'.gz';
        $in = fopen($copy, 'rb');
        $out = gzopen($gzipped, 'wb6');
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);

        return $gzipped;
    }

    /** Deletes the backups older than $keepDays, never the one just made. */
    private function deleteOldBackups(Filesystem $disk, string $newest, int $keepDays): int
    {
        $limit = now()->subDays($keepDays)->getTimestamp();
        $deleted = 0;
        foreach ($disk->files(config('cms.backup.folder')) as $path) {
            if ($path !== $newest && $disk->lastModified($path) < $limit) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }
}
