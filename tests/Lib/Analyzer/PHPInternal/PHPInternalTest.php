<?php

namespace Tests\Lib\Analyzer\PHPInternal;

use PhpModules\Lib\Analyzer;
use PhpModules\Lib\Errors\Undefined;
use PhpModules\Lib\Module;
use PhpModules\Lib\Modules;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Lib\Analyzer\AnalyzerTestCase;

function userDefinedFunction(): void
{
}

const USER_DEFINED_CONSTANT = 1;

class PHPInternalTest extends AnalyzerTestCase
{
    public function test_run_allowedToImportInternal(): void
    {
        /* Given */
        $sampleA = Module::strict('Sample\ModuleA', []);
        $modules = Modules::create(__DIR__ . '/Sample', [$sampleA]);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $this->assertFalse($result->hasErrors());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function builtIns(): array
    {
        return [
            'class' => ['stdClass'],
            'final class' => ['Closure'],
            'interface' => ['Countable'],
            'interface implemented by exceptions' => ['Throwable'],
            'function' => ['strlen'],
            'constant' => ['PHP_EOL'],
        ];
    }

    #[DataProvider('builtIns')]
    public function test_run_allowedToImportBuiltIn(string $builtIn): void
    {
        /* Given */
        $moduleA = Module::strict('App\ModuleA', []);
        $modules = Modules::create(__DIR__, [$moduleA]);
        $file = $this->file('App\ModuleA', ['App\ModuleA\ClassA'], [$builtIn]);

        /* When */
        $result = Analyzer::create($modules, [$file])->analyze();

        /* Then */
        $this->assertFalse($result->hasErrors());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notBuiltIns(): array
    {
        return [
            'unknown global name' => ['NotABuiltIn'],
            'user-defined function' => [__NAMESPACE__ . '\userDefinedFunction'],
            'user-defined constant' => [__NAMESPACE__ . '\USER_DEFINED_CONSTANT'],
        ];
    }

    #[DataProvider('notBuiltIns')]
    public function test_run_notAllowedToImportUndefinedNonBuiltIn(string $import): void
    {
        /* Given */
        $moduleA = Module::strict('App\ModuleA', []);
        $modules = Modules::create(__DIR__, [$moduleA]);
        $file = $this->file('App\ModuleA', ['App\ModuleA\ClassA'], [$import]);

        /* When */
        $result = Analyzer::create($modules, [$file])->analyze();

        /* Then */
        $errors = $result->getFileSpecificErrors();
        $this->assertCount(1, $errors);
        $this->assertInstanceOf(Undefined::class, $errors[0]);
    }
}
