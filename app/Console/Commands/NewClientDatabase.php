<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives a client project its own PostgreSQL database and user, so no two clients ever share data.
 *
 * Connects to PostgreSQL as an admin (on a Mac with Homebrew, your macOS user, no password),
 * creates a user and a database with the client's name, writes them into .env and runs the migrations.
 * Refuses to touch a database or user that already exists.
 */
#[Signature('cms:novo-cliente
    {nome : Nome do cliente, ex. "Padaria Silva" (a base de dados fica padaria_silva)}
    {--host=127.0.0.1} {--port=5432}
    {--admin-user= : Utilizador administrador do PostgreSQL (por omissão, o teu utilizador do sistema)}
    {--admin-password= : Palavra-passe desse utilizador (vazia no Homebrew)}
    {--seed : Carregar também os dados de demonstração}
    {--env-file= : Ficheiro .env a escrever (por omissão, o .env do projeto)}')]
#[Description('Criar a base de dados PostgreSQL própria de um cliente, escrever o .env e correr as migrações')]
class NewClientDatabase extends Command
{
    public function handle(): int
    {
        $name = (string) $this->argument('nome');
        $database = Str::of(Str::ascii($name))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(63, '')->toString();

        if (! preg_match('/^[a-z][a-z0-9_]{2,62}\z/', $database)) {
            $this->error("O nome \"$name\" não dá um nome de base de dados válido (letras, números e _, a começar por uma letra, 3 a 63 caracteres).");

            return self::FAILURE;
        }

        config(['database.connections.cms_admin' => [
            'driver' => 'pgsql',
            'host' => $this->option('host'),
            'port' => $this->option('port'),
            'database' => 'postgres',
            'username' => $this->option('admin-user') ?: (getenv('USER') ?: 'postgres'),
            'password' => (string) $this->option('admin-password'),
            'charset' => 'utf8',
            'sslmode' => 'prefer',
        ]]);

        try {
            $admin = DB::connection('cms_admin');
            $admin->getPdo();
        } catch (Throwable $e) {
            $this->error('Não consegui ligar ao PostgreSQL como administrador: '.$e->getMessage());
            $this->line('No Mac: confirma que corre (brew services start postgresql@17) ou indica --admin-user e --admin-password.');

            return self::FAILURE;
        }

        if ($admin->selectOne('SELECT 1 AS found FROM pg_database WHERE datname = ?', [$database])) {
            $this->error("A base de dados \"$database\" já existe. Não lhe toquei. Escolhe outro nome ou apaga-a primeiro.");

            return self::FAILURE;
        }
        if ($admin->selectOne('SELECT 1 AS found FROM pg_roles WHERE rolname = ?', [$database])) {
            $this->error("O utilizador \"$database\" já existe no PostgreSQL. Não lhe toquei. Escolhe outro nome ou apaga-o primeiro.");

            return self::FAILURE;
        }

        $password = Str::password(32, symbols: false);
        // Identifiers are checked by the regex above, so quoting them is safe; the password has letters and digits only.
        $admin->statement("CREATE ROLE \"$database\" LOGIN PASSWORD '$password'");
        $admin->statement("CREATE DATABASE \"$database\" OWNER \"$database\" ENCODING 'UTF8'");
        $admin->statement("REVOKE ALL ON DATABASE \"$database\" FROM PUBLIC");
        DB::purge('cms_admin');

        $settings = [
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $this->option('host'),
            'DB_PORT' => $this->option('port'),
            'DB_DATABASE' => $database,
            'DB_USERNAME' => $database,
            'DB_PASSWORD' => $password,
            // Each client gets its own key, so encryption and signed links (preview) are never shared.
            'APP_KEY' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'CMS_SITE_NAME' => '"'.str_replace(['"', '$', '\\'], '', $name).'"',
        ];
        $envFile = $this->option('env-file') ?: base_path('.env');
        $this->writeEnv($envFile, $settings);

        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.host' => $settings['DB_HOST'],
            'database.connections.pgsql.port' => $settings['DB_PORT'],
            'database.connections.pgsql.database' => $database,
            'database.connections.pgsql.username' => $database,
            'database.connections.pgsql.password' => $password,
            'app.key' => $settings['APP_KEY'],
            'cms.site.name' => $name,
            'cms.site.demo_name' => $name,
        ]);
        DB::purge('pgsql');

        $this->call('migrate', ['--force' => true, '--database' => 'pgsql']);
        if ($this->option('seed')) {
            $this->call('db:seed', ['--force' => true, '--database' => 'pgsql']);
        }

        $this->newLine();
        $this->info("Base de dados do cliente pronta: $database");
        $this->table(['Para ligar no DBeaver', ''], [
            ['Anfitrião', $settings['DB_HOST']],
            ['Porta', $settings['DB_PORT']],
            ['Base de dados', $database],
            ['Utilizador', $database],
            ['Palavra-passe', 'está no '.basename($envFile).' (DB_PASSWORD)'],
        ]);

        return self::SUCCESS;
    }

    /** Sets each key in the .env file, replacing the line if it exists (commented or not) or adding it at the end. */
    private function writeEnv(string $path, array $settings): void
    {
        $content = is_file($path) ? file_get_contents($path) : '';
        if ($content !== '') {
            copy($path, $path.'.backup');
        }

        foreach ($settings as $key => $value) {
            $line = $key.'='.$value;
            $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
            $content = preg_match($pattern, $content)
                ? preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content, 1)
                : rtrim($content, "\n")."\n".$line."\n";
        }

        file_put_contents($path, $content);
    }
}
