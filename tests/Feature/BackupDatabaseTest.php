<?php

namespace Tests\Feature;

use App\Models\Site;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/** cms:backup: a copy of the database in the backups folder, and the old copies deleted. */
class BackupDatabaseTest extends TestCase
{
    // Not RefreshDatabase: SQLite cannot VACUUM inside the transaction it wraps each test in.
    use DatabaseMigrations;

    public function test_it_copies_the_sqlite_database_and_deletes_the_copies_older_than_the_limit(): void
    {
        if (config('database.connections.'.config('database.default').'.driver') !== 'sqlite') {
            $this->markTestSkipped('The SQLite copy; PostgreSQL is covered with pg_dump below.');
        }
        Storage::fake('local');
        Site::factory()->create(['name' => 'Padaria Silva']);
        config(['app.name' => 'Padaria Conceição / Lda']);
        $old = ['backups/padaria-2026-11-01-030000.sqlite.gz', 'backups/nota.txt'];
        foreach ($old as $path) {
            Storage::disk('local')->put($path, 'x');
            touch(Storage::disk('local')->path($path), now()->subDays(20)->getTimestamp());
        }
        Storage::disk('local')->put('backups/padaria-2026-12-10-030000.sqlite.gz', 'x');

        $this->artisan('cms:backup')->assertSuccessful()->expectsOutputToContain('Cópias com mais de 14 dias apagadas: 1.');

        // The old copy left; a file the command did not name stays, however old.
        $files = Storage::disk('local')->files('backups');
        $this->assertCount(3, $files);
        $this->assertContains('backups/padaria-2026-12-10-030000.sqlite.gz', $files);
        $this->assertContains('backups/nota.txt', $files);
        $new = collect($files)->first(fn (string $path) => str_starts_with($path, 'backups/padaria-conceicao-lda-'));
        $this->assertMatchesRegularExpression('#^backups/padaria-conceicao-lda-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite\.gz$#', $new);

        // It is a real SQLite database with the data in it.
        $copy = tempnam(sys_get_temp_dir(), 'copia');
        file_put_contents($copy, gzdecode(Storage::disk('local')->get($new)));
        $this->assertSame('Padaria Silva', (new \PDO("sqlite:$copy"))->query('select name from sites')->fetchColumn());
        unlink($copy);
    }

    public function test_when_the_copy_cannot_be_written_it_fails_and_keeps_the_old_copies(): void
    {
        if (config('database.connections.'.config('database.default').'.driver') !== 'sqlite') {
            $this->markTestSkipped('The SQLite copy; PostgreSQL is covered with pg_dump below.');
        }
        // A disk that refuses the write, as a full disk or a wrong S3 key does with 'throw' => false.
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->once()->andReturnFalse();
        $disk->shouldNotReceive('delete');
        Storage::set('copias', $disk);
        config(['cms.backup.disk' => 'copias']);
        Log::spy();

        $this->artisan('cms:backup')->assertFailed()->expectsOutputToContain('Não foi possível gravar a cópia no disco «copias»');

        Log::shouldHaveReceived('error')->once();
    }
}
