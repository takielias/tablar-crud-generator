<?php

namespace Tablar\CrudGenerator\Tests\Feature;

use Tablar\CrudGenerator\Tests\TestCase;

/**
 * Locks the package's composer.json contract — fails loudly if a future
 * edit drops the modern Laravel range or re-introduces the abandoned
 * rdx/laravelcollective-html dependency.
 */
class ComposerJsonContractTest extends TestCase
{
    private function composer(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_php_constraint_targets_8_3_minimum(): void
    {
        $php = $this->composer()['require']['php'] ?? '';
        $this->assertStringContainsString('^8.3', $php);
    }

    public function test_illuminate_support_constraint_covers_l11_l12_l13(): void
    {
        $constraint = $this->composer()['require']['illuminate/support'] ?? '';
        foreach (['^11.0', '^12.0', '^13.0'] as $major) {
            $this->assertStringContainsString($major, $constraint);
        }
    }

    public function test_html_dep_uses_rdx_laravelcollective_html(): void
    {
        $require = $this->composer()['require'] ?? [];
        $this->assertArrayHasKey('rdx/laravelcollective-html', $require);
        $this->assertStringContainsString('^6.', $require['rdx/laravelcollective-html']);
    }

    public function test_no_loose_legacy_constraints_remain(): void
    {
        $require = $this->composer()['require'] ?? [];
        foreach ($require as $package => $constraint) {
            $this->assertStringNotContainsString('>=10.0', $constraint, "Package {$package} retains legacy >=10.0 constraint");
        }
    }
}
