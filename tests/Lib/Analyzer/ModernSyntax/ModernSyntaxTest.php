<?php

namespace Tests\Lib\Analyzer\ModernSyntax;

use PhpModules\Lib\Analyzer;
use PhpModules\Lib\Errors\MissingDependency;
use PhpModules\Lib\Module;
use PhpModules\Lib\Modules;
use PHPUnit\Framework\TestCase;

class ModernSyntaxTest extends TestCase
{
    const SAMPLE_DIR = __DIR__ . '/Sample';

    public function test_run_syntaxUpToPhp86ShouldBeAnalyzed(): void
    {
        /* Given */
        $sampleA = Module::create('Sample\ModuleA');
        $sampleB = Module::create('Sample\ModuleB');
        $modules = Modules::create(self::SAMPLE_DIR, [$sampleA, $sampleB]);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $errors = $result->getFileSpecificErrors();
        $this->assertCount(1, $errors);
        $this->assertInstanceOf(MissingDependency::class, $errors[0]);
        $this->assertEquals('ClassB.php', basename($errors[0]->getFile()));
    }
}
