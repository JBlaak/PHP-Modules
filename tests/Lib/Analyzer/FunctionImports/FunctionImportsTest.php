<?php

namespace Tests\Lib\Analyzer\FunctionImports;

use PhpModules\Lib\Analyzer;
use PhpModules\Lib\Errors\MissingDependency;
use PhpModules\Lib\Module;
use PhpModules\Lib\Modules;
use PHPUnit\Framework\TestCase;

class FunctionImportsTest extends TestCase
{
    public function test_run_builtInFunctionsAndConstantsAreAllowed_namespacedOnesNeedDependency(): void
    {
        /* Given */
        $moduleB = Module::create('Sample\ModuleB');
        $moduleA = Module::create('Sample\ModuleA', [$moduleB]);
        $modules = Modules::create(__DIR__ . '/Sample', [$moduleA, $moduleB]);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $this->assertFalse($result->hasErrors(), print_r(array_map(fn($e) => $e->getMessage(), $result->getFileSpecificErrors()), true));
    }

    public function test_run_namespacedFunctionAndConstantWithoutDependency_reportsMissingDependency(): void
    {
        /* Given */
        $moduleB = Module::create('Sample\ModuleB');
        $moduleA = Module::create('Sample\ModuleA');
        $modules = Modules::create(__DIR__ . '/Sample', [$moduleA, $moduleB]);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $this->assertCount(2, $result->getFileSpecificErrors());
        foreach ($result->getFileSpecificErrors() as $error) {
            $this->assertInstanceOf(MissingDependency::class, $error);
        }
        $imports = array_map(fn($error) => $error instanceof MissingDependency ? (string)$error->import : null, $result->getFileSpecificErrors());
        $this->assertSame(['Sample\ModuleB\helper', 'Sample\ModuleB\SOME_CONSTANT'], $imports);
    }
}
