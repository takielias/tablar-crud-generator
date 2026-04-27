<?php

namespace Tablar\CrudGenerator\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tablar\CrudGenerator\Commands\CrudGenerator;
use Tablar\CrudGenerator\Tests\TestCase;

/**
 * Asserts the driver-agnostic refactor of GeneratorCommand::getColumns()
 * and getFilteredColumns()/modelReplacements() works against a SQLite
 * :memory: connection — the new code paths use Schema::getColumns() and
 * must not regress on the sample shapes (nullable, deleted_at, etc.).
 */
class SchemaIntrospectionTest extends TestCase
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

        Schema::create('posts', function (Blueprint $t): void {
            $t->id();
            $t->string('title');
            $t->text('body')->nullable();
            $t->unsignedBigInteger('author_id');
            $t->timestamps();
            $t->softDeletes();
        });
    }

    private function command(): CrudGenerator
    {
        $cmd = $this->app->make(CrudGenerator::class);
        // Set protected property `table` via reflection so we can exercise
        // the protected getColumns()/getFilteredColumns()/modelReplacements()
        $ref = new \ReflectionClass($cmd);
        $prop = $ref->getProperty('table');
        $prop->setAccessible(true);
        $prop->setValue($cmd, 'posts');

        return $cmd;
    }

    private function invoke(CrudGenerator $cmd, string $method): mixed
    {
        $ref = new \ReflectionMethod($cmd, $method);
        $ref->setAccessible(true);

        return $ref->invoke($cmd);
    }

    public function test_get_columns_returns_schema_array_shape(): void
    {
        $columns = $this->invoke($this->command(), 'getColumns');

        $this->assertNotEmpty($columns);
        $names = array_column($columns, 'name');
        $this->assertContains('id', $names);
        $this->assertContains('title', $names);
        $this->assertContains('body', $names);
        $this->assertContains('author_id', $names);
        $this->assertContains('deleted_at', $names);

        $first = $columns[0];
        $this->assertArrayHasKey('name', $first);
        $this->assertArrayHasKey('nullable', $first);
        $this->assertArrayHasKey('type', $first);
    }

    public function test_get_filtered_columns_excludes_unwanted(): void
    {
        $filtered = $this->invoke($this->command(), 'getFilteredColumns');

        $this->assertNotContains('id', $filtered);
        $this->assertNotContains('created_at', $filtered);
        $this->assertNotContains('updated_at', $filtered);
        $this->assertNotContains('deleted_at', $filtered);

        $this->assertContains('title', $filtered);
        $this->assertContains('body', $filtered);
        $this->assertContains('author_id', $filtered);
    }

    public function test_model_replacements_marks_required_for_non_nullable(): void
    {
        $replacements = $this->invoke($this->command(), 'modelReplacements');

        $this->assertArrayHasKey('{{rules}}', $replacements);
        $rules = $replacements['{{rules}}'];

        $this->assertStringContainsString("'title' => 'required'", $rules);
        $this->assertStringContainsString("'author_id' => 'required'", $rules);
        $this->assertStringNotContainsString("'body' => 'required'", $rules);
    }

    public function test_model_replacements_emits_softdeletes_when_deleted_at_present(): void
    {
        $replacements = $this->invoke($this->command(), 'modelReplacements');

        $this->assertArrayHasKey('{{softDeletes}}', $replacements);
        $this->assertArrayHasKey('{{softDeletesNamespace}}', $replacements);
        $this->assertStringContainsString('use SoftDeletes;', $replacements['{{softDeletes}}']);
        $this->assertStringContainsString('SoftDeletes', $replacements['{{softDeletesNamespace}}']);
    }

    public function test_model_replacements_omits_softdeletes_when_no_deleted_at(): void
    {
        Schema::dropIfExists('posts');
        Schema::create('posts', function (Blueprint $t): void {
            $t->id();
            $t->string('title');
            $t->timestamps();
        });

        $replacements = $this->invoke($this->command(), 'modelReplacements');

        $this->assertSame('', $replacements['{{softDeletes}}']);
        $this->assertSame('', $replacements['{{softDeletesNamespace}}']);
    }
}
