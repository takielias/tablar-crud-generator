<?php

namespace Tablar\CrudGenerator\Tests\Unit;

use Tablar\CrudGenerator\Tests\TestCase;

class CrudServiceProviderTest extends TestCase
{
    public function test_crud_command_is_registered(): void
    {
        $commands = \Artisan::all();

        $this->assertArrayHasKey('make:crud', $commands);
    }

    public function test_config_can_be_published(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'crud', '--force' => true])
            ->assertExitCode(0);
    }

    public function test_config_values_are_loaded(): void
    {
        $this->assertEquals('App\Models', config('crud.model.namespace'));
        $this->assertEquals('App\Http\Controllers', config('crud.controller.namespace'));
        $this->assertEquals('tablar::page', config('crud.layout'));
        $this->assertIsArray(config('crud.model.unwantedColumns'));
        $this->assertContains('id', config('crud.model.unwantedColumns'));
        $this->assertContains('password', config('crud.model.unwantedColumns'));
    }
}
