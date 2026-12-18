<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        // The temporary copies hold the whole database: readable only by this user.
        $previousUmask = umask(0077);
        $temporary = tempnam(sys_get_temp_dir(), 'cms-backup-');

        try {
            [$extension, $file] = match ($settings['driver'] ?? null) {
                'pgsql' => ['dump', $this->dumpPostgres($settings, $temporary)],
                'sqlite' => ['sqlite.gz', $this->dumpSqlite($connection, $temporary)],
                default => throw new RuntimeException("A base de dados «{$connection}» usa um motor que o cms:backup não sabe copiar."),
            };

            $disk = Storage::disk(config('cms.backup.disk'));
            $name = config('cms.backup.folder').'/'.(Str::slug((string) config('app.name')) ?: 'cms').'-'.now()->format('Y-m-d-His').'.'.$extension;
            $stream = fopen($file, 'rb');
            $written = $stream !== false && $disk->writeStream($name, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (! $written) {
                throw new RuntimeException('Não foi possível gravar a cópia no disco «'.config('cms.backup.disk').'» (espaço, permissões ou credenciais). As cópias antigas ficaram.');
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());
            Log::error('cms:backup falhou: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            umask($previousUmask);
            foreach ([$temporary, $temporary.'.sqlite', $temporary.'.gz'] as $leftover) {
                if (is_file($leftover)) {
                    unlink($leftover);
                }
            }
        }

        $deleted = $this->deleteOldBackups($disk, $name, $keepDays);
        $this->info("Cópia gravada em {$name} (disco «".config('cms.backup.disk')."»). Cópias com mais de {$keepDays} dias apagadas: {$deleted}.");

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
            ->env(array_filter([
                'PGPASSWORD' => (string) ($settings['password'] ?? ''),
                'PGSSLMODE' => (string) ($settings['sslmode'] ?? ''),
            ]))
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

    /** Deletes the backups older than $keepDays, never the one just made nor a file this command did not name. */
    private function deleteOldBackups(Filesystem $disk, string $newest, int $keepDays): int
    {
        $limit = now()->subDays($keepDays)->getTimestamp();
        $deleted = 0;
        foreach ($disk->files(config('cms.backup.folder')) as $path) {
            $isBackup = preg_match('/^[a-z0-9-]+-\d{4}-\d{2}-\d{2}-\d{6}\.(dump|sqlite\.gz)$/i', basename($path)) === 1;
            if ($isBackup && $path !== $newest && $disk->lastModified($path) < $limit) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }
}
