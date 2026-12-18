<?php

namespace Tests\Feature;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** cms:backup on PostgreSQL: pg_dump is faked, so this runs without a PostgreSQL server (and on any driver). */
class BackupDatabasePostgresTest extends TestCase
{
    public function test_it_dumps_postgresql_with_pg_dump_and_reports_when_pg_dump_fails(): void
    {
        Storage::fake('local');
        config([
            'database.default' => 'cliente',
            'database.connections.cliente' => ['driver' => 'pgsql', 'host' => 'db.local', 'port' => 5433, 'database' => 'padaria_silva', 'username' => 'padaria_silva', 'password' => 'segredo', 'sslmode' => 'require'],
            'cms.backup.pg_dump' => '/opt/pg17/bin/pg_dump',
        ]);
        Process::fake(function (PendingProcess $process) {
            $file = substr(collect($process->command)->first(fn (string $arg) => str_starts_with($arg, '--file=')), 7);
            file_put_contents($file, 'PGDMP');

            return Process::result();
        });

        $this->artisan('cms:backup')->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === '/opt/pg17/bin/pg_dump'
            && in_array('--format=custom', $process->command, true)
            && in_array('--dbname=padaria_silva', $process->command, true)
            && in_array('--host=db.local', $process->command, true)
            && $process->environment === ['PGPASSWORD' => 'segredo', 'PGSSLMODE' => 'require']);
        $this->assertSame('PGDMP', Storage::disk('local')->get(Storage::disk('local')->files('backups')[0]));

        Process::fake(fn () => Process::result(errorOutput: 'server version mismatch', exitCode: 1));
        $this->artisan('cms:backup')->assertFailed()->expectsOutputToContain('server version mismatch');
        $this->assertCount(1, Storage::disk('local')->files('backups'));
    }
}
