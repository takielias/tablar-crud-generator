<?php

namespace Tablar\CrudGenerator\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tablar\CrudGenerator\Commands\CrudGenerator;
use Tablar\CrudGenerator\ModelGenerator;
use Tablar\CrudGenerator\Tests\TestCase;

/**
 * Multi-driver matrix: same fixture, same generator, asserts identical
 * Eloquent inference across all three officially supported drivers:
 *
 *   - SQLite (Laravel 11+ default; bundled in PHP)
 *   - MySQL  (covered via wire-compatible MariaDB 10.11 in DDEV)
 *   - PostgreSQL 16 (DDEV sidecar at `pgsql:5432`, see
 *     `.ddev/docker-compose.postgres.yaml`)
 *
 * Each leg provisions its own per-test database and tears it down via
 * the finally block. Tests skip cleanly if a driver is unreachable so
 * the suite still runs on stripped-down CI environments.
 */
class MultiDriverIntrospectionTest extends TestCase
{
    private static array $sqliteSnapshot = [];

    public static function driverProvider(): array
    {
        return [
            'sqlite :memory:'         => ['sqlite'],
            'mysql (MariaDB in DDEV)' => ['mariadb'],
            'pgsql (Postgres 16)'     => ['pgsql'],
        ];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        $app['config']->set('database.connections.mariadb', [
            'driver' => 'mariadb',
            'host' => env('DB_HOST', 'db'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'crud_test_'.bin2hex(random_bytes(3))),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', 'root'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
        ]);

        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => env('PGSQL_HOST', 'pgsql'),
            'port' => env('PGSQL_PORT', '5432'),
            'database' => env('PGSQL_DATABASE', 'crud_test_'.bin2hex(random_bytes(3))),
            'username' => env('PGSQL_USERNAME', 'postgres'),
            'password' => env('PGSQL_PASSWORD', 'postgres'),
            'charset' => 'utf8',
            'prefix' => '',
            'schema' => 'public',
            'sslmode' => 'prefer',
        ]);
    }

    private function bootDriver(string $connection): void
    {
        config()->set('database.default', $connection);

        if ($connection === 'mariadb') {
            try {
                $db = config('database.connections.mariadb.database');
                config()->set('database.connections.mariadb.database', null);
                \DB::connection('mariadb')->statement("CREATE DATABASE IF NOT EXISTS `{$db}`");
                \DB::purge('mariadb');
                config()->set('database.connections.mariadb.database', $db);
                \DB::connection('mariadb')->statement("USE `{$db}`");
            } catch (\Throwable $e) {
                $this->markTestSkipped("MariaDB unreachable: {$e->getMessage()}");
            }
        }

        if ($connection === 'pgsql') {
            try {
                $db = config('database.connections.pgsql.database');
                // Connect to the bootstrap `postgres` database to issue CREATE DATABASE
                config()->set('database.connections.pgsql.database', 'postgres');
                \DB::purge('pgsql');
                \DB::connection('pgsql')->statement("CREATE DATABASE \"{$db}\"");
                config()->set('database.connections.pgsql.database', $db);
                \DB::purge('pgsql');
            } catch (\Throwable $e) {
                $this->markTestSkipped("PostgreSQL unreachable: {$e->getMessage()}");
            }
        }

        Schema::dropIfExists('posts');
        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
        });
        Schema::create('posts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('title');
            $t->text('body')->nullable();
            $t->softDeletes();
        });
    }

    private function dropDriver(string $connection): void
    {
        if ($connection === 'mariadb') {
            try {
                $db = config('database.connections.mariadb.database');
                \DB::connection('mariadb')->statement("DROP DATABASE IF EXISTS `{$db}`");
            } catch (\Throwable) {
                // best effort
            }
        }

        if ($connection === 'pgsql') {
            try {
                $db = config('database.connections.pgsql.database');
                \DB::purge('pgsql');
                config()->set('database.connections.pgsql.database', 'postgres');
                \DB::connection('pgsql')->statement("DROP DATABASE IF EXISTS \"{$db}\" WITH (FORCE)");
            } catch (\Throwable) {
                // best effort
            }
        }
    }

    #[DataProvider('driverProvider')]
    public function test_generator_produces_consistent_inference(string $connection): void
    {
        $this->bootDriver($connection);

        try {
            $cmd = $this->app->make(CrudGenerator::class);
            $ref = new \ReflectionClass($cmd);
            $tableProp = $ref->getProperty('table');
            $tableProp->setAccessible(true);
            $tableProp->setValue($cmd, 'posts');

            $getColumns = new \ReflectionMethod($cmd, 'getColumns');
            $getColumns->setAccessible(true);
            $columns = $getColumns->invoke($cmd);

            $names = array_column($columns, 'name');
            sort($names);

            [$functions] = (new ModelGenerator('users', '*', 'App\\Models'))->getEloquentRelations();

            $snapshot = [
                'columns' => $names,
                'has_posts_relation' => $functions !== null && str_contains($functions, 'public function posts()'),
                'is_hasMany' => $functions !== null && str_contains($functions, '->hasMany('),
            ];

            if ($connection === 'sqlite') {
                self::$sqliteSnapshot = $snapshot;
            } else {
                $this->assertSame(
                    self::$sqliteSnapshot,
                    $snapshot,
                    "Inference differs between SQLite and {$connection}"
                );
            }

            $this->assertContains('title', $names);
            $this->assertContains('body', $names);
            $this->assertContains('user_id', $names);
            $this->assertContains('deleted_at', $names);
            $this->assertTrue($snapshot['has_posts_relation']);
            $this->assertTrue($snapshot['is_hasMany']);
        } finally {
            $this->dropDriver($connection);
        }
    }
}
