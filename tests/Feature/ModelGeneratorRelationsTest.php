<?php

namespace Tablar\CrudGenerator\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tablar\CrudGenerator\ModelGenerator;
use Tablar\CrudGenerator\Tests\TestCase;

/**
 * Asserts relationship inference works against the driver-agnostic Schema
 * API: hasMany for non-unique FK columns, hasOne for unique/PK FK columns,
 * inbound + outbound directions.
 */
class ModelGeneratorRelationsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
        });

        Schema::create('posts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('title');
        });

        Schema::create('profiles', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained();
            $t->text('bio')->nullable();
        });
    }

    public function test_user_has_many_posts(): void
    {
        [$functions, $properties] = (new ModelGenerator('users', '*', 'App\\Models'))->getEloquentRelations();

        $this->assertNotNull($functions);
        $this->assertStringContainsString('public function posts()', $functions);
        $this->assertStringContainsString('hasMany', $functions);
        $this->assertStringContainsString('@property Post[] $posts', $properties);
    }

    public function test_user_has_one_profile_when_fk_unique(): void
    {
        [$functions, $properties] = (new ModelGenerator('users', '*', 'App\\Models'))->getEloquentRelations();

        $this->assertStringContainsString('public function profile()', $functions);
        $this->assertStringContainsString('hasOne', $functions);
        $this->assertStringContainsString('@property Profile $profile', $properties);
    }

    public function test_post_has_user_outbound_relation(): void
    {
        [$functions, $properties] = (new ModelGenerator('posts', '*', 'App\\Models'))->getEloquentRelations();

        $this->assertStringContainsString('public function user()', $functions);
        $this->assertStringContainsString('@property User $user', $properties);
    }

    public function test_orphan_table_returns_no_relations(): void
    {
        Schema::create('settings', function (Blueprint $t): void {
            $t->id();
            $t->string('key')->unique();
            $t->string('value');
        });

        [$functions, $properties] = (new ModelGenerator('settings', '*', 'App\\Models'))->getEloquentRelations();

        $this->assertNull($functions);
        $this->assertSame('*', $properties);
    }
}
