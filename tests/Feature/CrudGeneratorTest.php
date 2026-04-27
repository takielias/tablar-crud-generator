<?php

namespace Tablar\CrudGenerator\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Tablar\CrudGenerator\Tests\TestCase;

/**
 * Feature tests for the CRUD generator command.
 *
 * Runs against SQLite :memory: by default — no external DB required.
 * The driver-agnostic Schema API (Laravel 11+) lets the generator work
 * across MySQL, MariaDB, PostgreSQL, SQLite, and SQL Server alike;
 * see CrudGeneratorMultiDriverTest for live multi-driver coverage.
 */
class CrudGeneratorTest extends TestCase
{
    private Filesystem $files;

    private string $testTable = 'crud_test_posts';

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

        // Override the production layout so tests don't depend on the
        // tablar package being installed alongside crud-generator. The
        // generator falls back to scaffolding a layouts.app stub.
        $app['config']->set('crud.layout', 'layouts.app');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;

        Schema::create($this->testTable, function ($table) {
            $table->id();
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('slug');
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        $this->cleanGeneratedFiles('CrudTestPost');
        $this->cleanGeneratedFiles('Article');
        $this->cleanGeneratedFiles('CrudTestSoftItem');

        parent::tearDown();
    }

    private function cleanGeneratedFiles(string $modelName): void
    {
        $controllerPath = app_path("Http/Controllers/{$modelName}Controller.php");
        $modelPath = app_path("Models/{$modelName}.php");

        if ($this->files->exists($controllerPath)) {
            $this->files->delete($controllerPath);
        }

        if ($this->files->exists($modelPath)) {
            $this->files->delete($modelPath);
        }

        $patterns = [
            strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $modelName)),
            strtolower($modelName),
        ];

        foreach ($patterns as $dir) {
            $viewPath = resource_path("views/{$dir}");
            if ($this->files->isDirectory($viewPath)) {
                $this->files->deleteDirectory($viewPath);
            }
        }
    }

    private function getOriginalRoutes(): string
    {
        $routesPath = base_path('routes/web.php');

        return $this->files->exists($routesPath)
            ? $this->files->get($routesPath)
            : '';
    }

    private function restoreRoutesFile(string $originalContent): void
    {
        $this->files->put(base_path('routes/web.php'), $originalContent);
    }

    public function test_crud_generator_creates_controller(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $controllerPath = app_path('Http/Controllers/CrudTestPostController.php');
        $this->assertFileExists($controllerPath);

        $content = $this->files->get($controllerPath);
        $this->assertStringContainsString('class CrudTestPostController', $content);
        $this->assertStringContainsString('use App\Models\CrudTestPost;', $content);
        $this->assertStringContainsString('function index()', $content);
        $this->assertStringContainsString('function create()', $content);
        $this->assertStringContainsString('function store(', $content);
        $this->assertStringContainsString('function show(', $content);
        $this->assertStringContainsString('function edit(', $content);
        $this->assertStringContainsString('function update(', $content);
        $this->assertStringContainsString('function destroy(', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_crud_generator_creates_model(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $modelPath = app_path('Models/CrudTestPost.php');
        $this->assertFileExists($modelPath);

        $content = $this->files->get($modelPath);
        $this->assertStringContainsString('class CrudTestPost extends Model', $content);
        $this->assertStringContainsString("'title'", $content);
        $this->assertStringContainsString("'body'", $content);
        $this->assertStringContainsString("'slug'", $content);
        $this->assertStringContainsString("'is_published'", $content);
        $this->assertStringContainsString('$fillable', $content);
        $this->assertStringContainsString('$rules', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_model_excludes_unwanted_columns(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $modelPath = app_path('Models/CrudTestPost.php');
        $content = $this->files->get($modelPath);

        $fillableMatch = [];
        preg_match('/\$fillable\s*=\s*\[([^\]]*)\]/', $content, $fillableMatch);
        $fillableContent = $fillableMatch[1] ?? '';

        $this->assertStringNotContainsString("'id'", $fillableContent);
        $this->assertStringNotContainsString("'created_at'", $fillableContent);
        $this->assertStringNotContainsString("'updated_at'", $fillableContent);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_model_generates_required_validation_rules(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $modelPath = app_path('Models/CrudTestPost.php');
        $content = $this->files->get($modelPath);

        $this->assertStringContainsString("'title' => 'required'", $content);
        $this->assertStringContainsString("'slug' => 'required'", $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_nullable_columns_are_not_required(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $modelPath = app_path('Models/CrudTestPost.php');
        $content = $this->files->get($modelPath);

        $this->assertStringNotContainsString("'body' => 'required'", $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_crud_generator_creates_views(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $viewPath = resource_path('views/crud-test-post');

        $this->assertFileExists($viewPath.'/index.blade.php');
        $this->assertFileExists($viewPath.'/create.blade.php');
        $this->assertFileExists($viewPath.'/edit.blade.php');
        $this->assertFileExists($viewPath.'/show.blade.php');
        $this->assertFileExists($viewPath.'/form.blade.php');

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_index_view_contains_table_columns(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(resource_path('views/crud-test-post/index.blade.php'));

        $this->assertStringContainsString('<th>Title</th>', $content);
        $this->assertStringContainsString('<th>Body</th>', $content);
        $this->assertStringContainsString('<th>Slug</th>', $content);
        $this->assertStringContainsString('$crudTestPost->title', $content);
        $this->assertStringContainsString('$crudTestPost->body', $content);
        $this->assertStringContainsString('$crudTestPost->slug', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_form_view_contains_form_facade_calls(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(resource_path('views/crud-test-post/form.blade.php'));

        $this->assertStringContainsString('Form::label', $content);
        $this->assertStringContainsString('Form::text', $content);
        $this->assertStringContainsString('title', $content);
        $this->assertStringContainsString('body', $content);
        $this->assertStringContainsString('slug', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_show_view_contains_view_fields(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(resource_path('views/crud-test-post/show.blade.php'));

        $this->assertStringContainsString('$crudTestPost->title', $content);
        $this->assertStringContainsString('$crudTestPost->body', $content);
        $this->assertStringContainsString('$crudTestPost->slug', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_crud_generator_appends_route(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(base_path('routes/web.php'));
        $this->assertStringContainsString('CrudTestPostController::class', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_crud_generator_with_custom_route(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', [
            'name' => $this->testTable,
            '--route' => 'blog-posts',
        ])->assertSuccessful();

        $controllerContent = $this->files->get(app_path('Http/Controllers/CrudTestPostController.php'));
        $this->assertStringContainsString("route('blog-posts.index')", $controllerContent);

        $routeContent = $this->files->get(base_path('routes/web.php'));
        $this->assertStringContainsString("Route::resource('/blog-posts'", $routeContent);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_crud_generator_with_custom_crud_name(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', [
            'name' => $this->testTable,
            '--crud-name' => 'Article',
        ])->assertSuccessful();

        $this->assertFileExists(app_path('Http/Controllers/ArticleController.php'));
        $this->assertFileExists(app_path('Models/Article.php'));

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_crud_generator_fails_for_non_existent_table(): void
    {
        $this->artisan('make:crud', ['name' => 'non_existent_table'])
            ->expectsOutput('`non_existent_table` table not exist');
    }

    public function test_soft_deletes_included_when_deleted_at_column_exists(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        Schema::create('crud_test_soft_items', function ($table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        $this->artisan('make:crud', ['name' => 'crud_test_soft_items'])
            ->assertSuccessful();

        $modelPath = app_path('Models/CrudTestSoftItem.php');
        $content = $this->files->get($modelPath);

        $this->assertStringContainsString('use Illuminate\Database\Eloquent\SoftDeletes;', $content);
        $this->assertStringContainsString('use SoftDeletes;', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_soft_deletes_not_included_when_no_deleted_at_column(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $modelPath = app_path('Models/CrudTestPost.php');
        $content = $this->files->get($modelPath);

        $this->assertStringNotContainsString('SoftDeletes', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_controller_uses_correct_namespace(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(app_path('Http/Controllers/CrudTestPostController.php'));
        $this->assertStringContainsString('namespace App\Http\Controllers;', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_model_uses_correct_namespace(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(app_path('Models/CrudTestPost.php'));
        $this->assertStringContainsString('namespace App\Models;', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_views_use_configured_layout(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(resource_path('views/crud-test-post/index.blade.php'));
        $this->assertStringContainsString("@extends('layouts.app')", $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_controller_has_pagination(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(app_path('Http/Controllers/CrudTestPostController.php'));
        $this->assertStringContainsString('paginate(10)', $content);

        $this->restoreRoutesFile($originalRoutes);
    }

    public function test_controller_has_all_crud_methods(): void
    {
        $originalRoutes = $this->getOriginalRoutes();

        $this->artisan('make:crud', ['name' => $this->testTable])
            ->assertSuccessful();

        $content = $this->files->get(app_path('Http/Controllers/CrudTestPostController.php'));

        $this->assertStringContainsString('public function index()', $content);
        $this->assertStringContainsString('public function create()', $content);
        $this->assertStringContainsString('public function store(Request $request)', $content);
        $this->assertStringContainsString('public function show($id)', $content);
        $this->assertStringContainsString('public function edit($id)', $content);
        $this->assertStringContainsString('public function update(', $content);
        $this->assertStringContainsString('public function destroy($id)', $content);

        $this->restoreRoutesFile($originalRoutes);
    }
}
