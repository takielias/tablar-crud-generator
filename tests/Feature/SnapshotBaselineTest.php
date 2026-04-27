<?php

namespace Tablar\CrudGenerator\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use Tablar\CrudGenerator\Commands\CrudGenerator;
use Tablar\CrudGenerator\Tests\TestCase;

/**
 * Regression guard.
 *
 * Locks current state of stub files + command signature so any drift
 * during the modernization work is caught immediately. Update snapshots
 * only with explicit reason in PR description.
 */
class SnapshotBaselineTest extends TestCase
{
    private string $baselineDir;

    private string $stubsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baselineDir = __DIR__.'/../__snapshots__/baseline';
        $this->stubsDir = __DIR__.'/../../src/stubs';
    }

    public function test_stub_files_inventory_unchanged(): void
    {
        $files = $this->listStubFiles();
        sort($files);
        $actual = implode("\n", $files);
        $this->assertSnapshot('stub-inventory.txt', $actual);
    }

    public function test_stub_file_hashes_unchanged(): void
    {
        $hashes = [];
        foreach ($this->listStubFiles() as $relPath) {
            $hashes[$relPath] = hash_file('sha256', $this->stubsDir.'/'.$relPath);
        }
        ksort($hashes);
        $this->assertSnapshot('stub-hashes.json', json_encode($hashes, JSON_PRETTY_PRINT)."\n");
    }

    public function test_make_crud_signature_unchanged(): void
    {
        $command = $this->app->make(CrudGenerator::class);
        $signature = $command->getName().' '.implode(' ', array_map(
            fn ($d) => $d->getName().($d->isValueRequired() ? '=' : ''),
            $command->getDefinition()->getOptions()
        ));
        $this->assertSnapshot('make-crud-signature.txt', $signature."\n");
    }

    public function test_service_provider_publishes_unchanged(): void
    {
        $tags = ServiceProvider::publishableGroups();
        sort($tags);
        $this->assertSnapshot('publish-tags.txt', implode("\n", $tags)."\n");
    }

    private function listStubFiles(): array
    {
        $fs = new Filesystem;
        $files = [];
        foreach ($fs->allFiles($this->stubsDir) as $file) {
            $files[] = ltrim(str_replace($this->stubsDir, '', $file->getPathname()), '/\\');
        }

        return $files;
    }

    private function assertSnapshot(string $name, string $actual): void
    {
        $path = $this->baselineDir.'/'.$name;
        if (! is_dir($this->baselineDir)) {
            mkdir($this->baselineDir, 0755, true);
        }
        if (getenv('UPDATE_SNAPSHOTS') === '1' || ! file_exists($path)) {
            file_put_contents($path, $actual);
            $this->markTestSkipped("Wrote baseline: {$name}");
        }
        $expected = file_get_contents($path);
        $this->assertSame($expected, $actual, "Snapshot drift in {$name}. If intentional, re-run with UPDATE_SNAPSHOTS=1 and commit changes.");
    }
}
