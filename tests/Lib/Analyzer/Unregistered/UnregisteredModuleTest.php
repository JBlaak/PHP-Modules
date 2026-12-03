<?php

namespace Tests\Lib\Analyzer\Unregistered;

use PhpModules\Lib\Analyzer;
use PhpModules\Lib\Errors\UnregisteredModule;
use PhpModules\Lib\Module;
use PhpModules\Lib\Modules;
use PHPUnit\Framework\TestCase;

class UnregisteredModuleTest extends TestCase
{
    const SAMPLE_DIR = __DIR__ . '/Sample';
    const CONFIG_FILE = __DIR__ . '/Config/modules.php';

    public function test_run_registeredModulesShouldNotGiveAnError(): void
    {
        /* Given */
        $moduleA = Module::create('Unregistered\ModuleA');
        $moduleB = Module::create('Unregistered\ModuleB', [$moduleA]);
        $modules = Modules::builder(self::SAMPLE_DIR)->register([$moduleA, $moduleB]);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $this->assertFalse($result->hasErrors());
    }

    public function test_run_unregisteredDependencyShouldGiveAnError(): void
    {
        /* Given */
        $moduleA = Module::create('Unregistered\ModuleA');
        $moduleB = Module::create('Unregistered\ModuleB', [$moduleA]);
        $modules = Modules::builder(self::SAMPLE_DIR)->register([$moduleB]);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $errors = $result->getFileSpecificErrors();
        $this->assertCount(1, $errors);
        $this->assertInstanceOf(UnregisteredModule::class, $errors[0]);
        $this->assertStringContainsString('`Unregistered\ModuleA` is defined but not registered', $errors[0]->getMessage());
        $this->assertStringContainsString('`Unregistered\ModuleB` depends on it', $errors[0]->getMessage());
    }

    public function test_run_modulesDefinedInDefinitionFileButNotRegisteredShouldGiveAnError(): void
    {
        /* Given */
        /** @var Modules $modules */
        $modules = require self::CONFIG_FILE;
        $modules->definedIn(self::CONFIG_FILE);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        $errors = $result->getFileSpecificErrors();
        $this->assertCount(2, $errors);
        $this->assertContainsOnlyInstancesOf(UnregisteredModule::class, $errors);
        $this->assertSame(self::CONFIG_FILE, $errors[0]->getFile());
        $this->assertSame(8, $errors[0]->getLine());
        $this->assertStringContainsString('`Unregistered\Forgotten`', $errors[0]->getMessage());
        $this->assertSame(9, $errors[1]->getLine());
        $this->assertStringContainsString('`Unregistered\AlsoForgotten`', $errors[1]->getMessage());
    }

    public function test_run_unregisteredModuleShouldOnlyBeReportedOnce(): void
    {
        /* Given */
        /** @var Modules $modules */
        $modules = require self::CONFIG_FILE;
        $forgotten = Module::create('Unregistered\Forgotten');
        $modules->register(Module::create('Unregistered\ModuleC', [$forgotten]));
        $modules->definedIn(self::CONFIG_FILE);

        /* When */
        $result = Analyzer::create($modules)->analyze();

        /* Then */
        // ModuleC's dependency on Forgotten is not also reported as unused
        $errors = $result->getFileSpecificErrors();
        $this->assertCount(2, $errors);
        $this->assertContainsOnlyInstancesOf(UnregisteredModule::class, $errors);
        $this->assertSame(8, $errors[0]->getLine());
        $this->assertStringContainsString('`Unregistered\Forgotten`', $errors[0]->getMessage());
    }
}
