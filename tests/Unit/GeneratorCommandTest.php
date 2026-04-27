<?php

namespace Tablar\CrudGenerator\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Tablar\CrudGenerator\Tests\TestCase;

class GeneratorCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('crud.model.namespace', 'App\Models');
        $this->app['config']->set('crud.controller.namespace', 'App\Http\Controllers');
        $this->app['config']->set('crud.layout', 'tablar::page');
    }

    public function test_stub_files_exist(): void
    {
        $stubPath = __DIR__.'/../../src/stubs/';
        $files = new Filesystem;

        $this->assertTrue($files->exists($stubPath.'Controller.stub'));
        $this->assertTrue($files->exists($stubPath.'Model.stub'));
        $this->assertTrue($files->exists($stubPath.'views/index.stub'));
        $this->assertTrue($files->exists($stubPath.'views/create.stub'));
        $this->assertTrue($files->exists($stubPath.'views/edit.stub'));
        $this->assertTrue($files->exists($stubPath.'views/show.stub'));
        $this->assertTrue($files->exists($stubPath.'views/form.stub'));
        $this->assertTrue($files->exists($stubPath.'views/form-field.stub'));
        $this->assertTrue($files->exists($stubPath.'views/view-field.stub'));
        $this->assertTrue($files->exists($stubPath.'layouts/app.stub'));
    }

    public function test_controller_stub_contains_required_placeholders(): void
    {
        $stub = file_get_contents(__DIR__.'/../../src/stubs/Controller.stub');

        $this->assertStringContainsString('{{controllerNamespace}}', $stub);
        $this->assertStringContainsString('{{modelNamespace}}', $stub);
        $this->assertStringContainsString('{{modelName}}', $stub);
        $this->assertStringContainsString('{{modelNamePluralLowerCase}}', $stub);
        $this->assertStringContainsString('{{modelNameLowerCase}}', $stub);
        $this->assertStringContainsString('{{modelRoute}}', $stub);
        $this->assertStringContainsString('{{modelView}}', $stub);
    }

    public function test_model_stub_contains_required_placeholders(): void
    {
        $stub = file_get_contents(__DIR__.'/../../src/stubs/Model.stub');

        $this->assertStringContainsString('{{modelNamespace}}', $stub);
        $this->assertStringContainsString('{{modelName}}', $stub);
        $this->assertStringContainsString('{{fillable}}', $stub);
        $this->assertStringContainsString('{{rules}}', $stub);
        $this->assertStringContainsString('{{relations}}', $stub);
        $this->assertStringContainsString('{{properties}}', $stub);
        $this->assertStringContainsString('{{softDeletesNamespace}}', $stub);
        $this->assertStringContainsString('{{softDeletes}}', $stub);
    }

    public function test_form_field_stub_uses_form_facade(): void
    {
        $stub = file_get_contents(__DIR__.'/../../src/stubs/views/form-field.stub');

        $this->assertStringContainsString('Form::label', $stub);
        $this->assertStringContainsString('Form::text', $stub);
        $this->assertStringContainsString('{{column}}', $stub);
        $this->assertStringContainsString('{{modelNameLowerCase}}', $stub);
        $this->assertStringContainsString('is-invalid', $stub);
    }

    public function test_index_stub_contains_table_structure(): void
    {
        $stub = file_get_contents(__DIR__.'/../../src/stubs/views/index.stub');

        $this->assertStringContainsString('{{tableHeader}}', $stub);
        $this->assertStringContainsString('{{tableBody}}', $stub);
        $this->assertStringContainsString('{{modelRoute}}', $stub);
        $this->assertStringContainsString('{{modelNamePluralLowerCase}}', $stub);
        $this->assertStringContainsString('@forelse', $stub);
        $this->assertStringContainsString('@endforelse', $stub);
        $this->assertStringContainsString('pagination', $stub);
    }

    public function test_view_field_stub_contains_required_placeholders(): void
    {
        $stub = file_get_contents(__DIR__.'/../../src/stubs/views/view-field.stub');

        $this->assertStringContainsString('{{title}}', $stub);
        $this->assertStringContainsString('{{column}}', $stub);
        $this->assertStringContainsString('{{modelNameLowerCase}}', $stub);
    }

    public function test_crud_command_fails_for_non_existent_table(): void
    {
        $this->artisan('make:crud', ['name' => 'non_existent_table_xyz'])
            ->expectsOutput('`non_existent_table_xyz` table not exist')
            ->assertExitCode(1);
    }
}
