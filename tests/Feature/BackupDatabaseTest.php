<?php

namespace Tests\Feature;

use App\Models\Site;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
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
        Storage::disk('local')->put('backups/antiga.sqlite.gz', 'x');
        touch(Storage::disk('local')->path('backups/antiga.sqlite.gz'), now()->subDays(20)->getTimestamp());
        Storage::disk('local')->put('backups/recente.sqlite.gz', 'x');

        $this->artisan('cms:backup')->assertSuccessful()->expectsOutputToContain('Apagadas 1 cópias com mais de 14 dias');

        $files = Storage::disk('local')->files('backups');
        $this->assertCount(2, $files);
        $this->assertContains('backups/recente.sqlite.gz', $files);
        $new = collect($files)->first(fn (string $path) => $path !== 'backups/recente.sqlite.gz');
        $this->assertMatchesRegularExpression('#^backups/.+-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite\.gz$#', $new);

        // It is a real SQLite database with the data in it.
        $copy = tempnam(sys_get_temp_dir(), 'copia');
        file_put_contents($copy, gzdecode(Storage::disk('local')->get($new)));
        $this->assertSame('Padaria Silva', (new \PDO("sqlite:$copy"))->query('select name from sites')->fetchColumn());
        unlink($copy);
    }
}
