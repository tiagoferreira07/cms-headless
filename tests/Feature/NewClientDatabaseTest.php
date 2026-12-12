<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * cms:novo-cliente creates real databases, so it runs only against PostgreSQL (the CI Postgres job),
 * with the test connection's user as the admin.
 */
class NewClientDatabaseTest extends TestCase
{
    private string $envFile;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL.');
        }

        $this->envFile = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($this->envFile, "APP_NAME=Base\nAPP_KEY=base64:baseKeyOfTheTemplate=\nDB_CONNECTION=sqlite\n# DB_HOST=127.0.0.1\n");
        $this->dropClient('padaria_silva_teste');
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->dropClient('padaria_silva_teste');
            @unlink($this->envFile);
            @unlink($this->envFile.'.backup');
        }

        parent::tearDown();
    }

    public function test_it_creates_the_client_database_and_user_writes_the_env_and_migrates(): void
    {
        $this->artisan('cms:novo-cliente', $this->clientOptions('Padaria Silva Teste'))->assertSuccessful();

        $env = file_get_contents($this->envFile);
        $this->assertStringContainsString("DB_CONNECTION=pgsql\n", $env);
        $this->assertStringContainsString("DB_DATABASE=padaria_silva_teste\n", $env);
        $this->assertStringContainsString("DB_USERNAME=padaria_silva_teste\n", $env);
        $this->assertStringContainsString("APP_NAME=Base\n", $env);
        $this->assertMatchesRegularExpression('/^DB_PASSWORD=[A-Za-z0-9]{32}$/m', $env);
        $this->assertFileExists($this->envFile.'.backup');
        $this->assertStringNotContainsString('baseKeyOfTheTemplate', $env, 'The client gets its own APP_KEY.');
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:[A-Za-z0-9+\/=]{44}$/m', $env);

        $owner = DB::connection($this->adminConnection())->selectOne(
            "SELECT pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname = 'padaria_silva_teste'"
        );
        $this->assertSame('padaria_silva_teste', $owner->owner);
        $this->assertTrue(DB::connection('pgsql')->getSchemaBuilder()->hasTable('pages'), 'Migrations ran in the new database.');
    }

    public function test_it_refuses_a_database_that_already_exists(): void
    {
        $this->artisan('cms:novo-cliente', $this->clientOptions('Padaria Silva Teste'))->assertSuccessful();
        config(['database.connections.pgsql' => $this->originalConnection]);
        DB::purge('pgsql');

        $this->artisan('cms:novo-cliente', $this->clientOptions('padaria-silva teste'))
            ->expectsOutputToContain('já existe')
            ->assertFailed();
    }

    public function test_it_refuses_a_name_that_is_not_a_valid_database_name(): void
    {
        $this->artisan('cms:novo-cliente', $this->clientOptions('1 º'))->assertFailed();
    }

    private array $originalConnection = [];

    private function clientOptions(string $name): array
    {
        $this->originalConnection = $this->originalConnection ?: config('database.connections.pgsql');

        return [
            'nome' => $name,
            '--host' => $this->originalConnection['host'],
            '--port' => (string) $this->originalConnection['port'],
            '--admin-user' => $this->originalConnection['username'],
            '--admin-password' => (string) $this->originalConnection['password'],
            '--env-file' => $this->envFile,
        ];
    }

    private function adminConnection(): string
    {
        config(['database.connections.cleanup' => ['database' => 'postgres'] + ($this->originalConnection ?: config('database.connections.pgsql'))]);
        DB::purge('cleanup');

        return 'cleanup';
    }

    private function dropClient(string $name): void
    {
        $connection = DB::connection($this->adminConnection());
        $connection->statement("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$name' AND pid <> pg_backend_pid()");
        $connection->statement("DROP DATABASE IF EXISTS \"$name\"");
        $connection->statement("DROP ROLE IF EXISTS \"$name\"");
        DB::purge('cleanup');
    }
}
