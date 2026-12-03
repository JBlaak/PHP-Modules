<?php

namespace PhpModules\Lib;

use PhpModules\Attributes\Exposed;
use PhpModules\DocReader\DocReader;
use PhpModules\Exceptions\PHPModulesException;
use PhpModules\Lib\Domain\ClassName;
use PhpModules\Lib\Domain\FileDefinition;
use PhpModules\Lib\Domain\Importable;
use PhpModules\Lib\Domain\NamespaceName;
use PhpModules\Lib\Errors\Error;
use PhpModules\Lib\Errors\MissingDependency;
use PhpModules\Lib\Errors\NotPublicError;
use PhpModules\Lib\Errors\Undefined;
use PhpModules\Lib\Errors\UnregisteredModule;
use PhpModules\Lib\Errors\UnusedDependency;
use PhpModules\Lib\Internal\DefinitionsGatherer;
use PhpModules\Lib\Internal\ModuleDefinitionsParser;
use PhpModules\Lib\Internal\ModulesProcessor;
use PhpModules\Lib\Internal\SingleDependency;
use ReflectionClass;
use ReflectionFunction;

#[Exposed]
class Analyzer
{
    /**
     * Imports that are always allowed regardless of module configuration.
     * Matched as namespace parents, so any class under these namespaces is ignored.
     */
    private const GLOBAL_IGNORED_NAMESPACES = [
        'PhpModules\\Attributes',
    ];

    /**
     * @param Modules $modules
     * @param FileDefinition[] $fileDefinitions
     * @param DocReader $docReader
     */
    private function __construct(
        private Modules   $modules,
        private array     $fileDefinitions,
        private DocReader $docReader
    )
    {
    }

    /**
     * @param Modules $modules
     * @param FileDefinition[] $fileDefinitions
     * @return Analyzer
     * @throws PHPModulesException
     */
    public static function create(Modules $modules, array $fileDefinitions = []): Analyzer
    {
        $modulesProcessor = new ModulesProcessor($modules);
        $modules = $modulesProcessor->process();

        if (empty($fileDefinitions)) {
            $definitionsGatherer = new DefinitionsGatherer($modules);
            $fileDefinitions = $definitionsGatherer->gather();
        }

        return new Analyzer($modules, $fileDefinitions, new DocReader());
    }

    public function analyze(): AnalysisResult
    {
        $allDependencies = $this->listAllDependencies();

        /** @var Error[] $errors */
        $errors = [];
        foreach ($this->fileDefinitions as $fileDefinition) {
            foreach ($fileDefinition->imports as $import) {
                $errors = array_merge($errors, $this->getErrors($fileDefinition, $import, $allDependencies));
            }
        }

        $errors = array_merge($errors, $this->getErrorsFromUnusedDependencies($allDependencies));
        $errors = array_merge($errors, $this->getErrorsFromUnregisteredModules());

        return new AnalysisResult($errors, []);
    }

    /**
     * @param FileDefinition $fileDefinition
     * @param Importable $import
     * @param SingleDependency[] $allDependencies
     * @return Error[]
     */
    private function getErrors(FileDefinition $fileDefinition, Importable $import, array $allDependencies): array
    {

        // Make sure the import isn't ignored
        if ($this->docReader->isIgnoredImport($import->phpdoc)) {
            return [];
        }

        // Globally ignored imports (framework attributes) are always allowed
        if ($this->isGloballyIgnored($import)) {
            return [];
        }

        // Check if file is part of some module, if not, no errors
        $moduleOfFile = $this->findModule($fileDefinition);

        if ($moduleOfFile === null) {
            return [];
        }

        // See if import is part of a module
        // if allowed to import undefined modules no errors
        $moduleOfImport = $this->getModule($import);
        if ($this->modules->allowUndefinedModules && $moduleOfImport === null) {
            return [];
        }
        //If import is from a PHP internal module even if we're not allowing undefined modules we should allow it
        if ($moduleOfImport === null && $this->isInternalModule($import)) {
            return [];
        }

        // It is always allowed to import from your own module
        if ($moduleOfImport === $moduleOfFile) {
            return [];
        }

        //If module of namespace is importing the module of import the dependency is used
        if ($moduleOfImport !== null) {
            $this->markUsed($moduleOfFile, $moduleOfImport, $allDependencies);
        }

        // The import must come from a module the file's module depends on. This is checked before
        // the strict check below: whether there is a dependency at all matters more than whether
        // the imported class is exposed
        if (!$this->isDeclaredDependency($moduleOfFile, $import)) {
            if ($moduleOfImport === null) {
                return [new Undefined($fileDefinition->file, $import)];
            }
            return [new MissingDependency($fileDefinition->file, $import, $moduleOfFile, $moduleOfImport)];
        }

        // If module of import is marked as a strict module the import should be marked as public
        if (
            $moduleOfImport !== null
            && $moduleOfImport->strict
            && !$this->isMarkedAsPublic($import)
        ) {
            return [new NotPublicError($fileDefinition->file, $import, $moduleOfImport)];
        }

        return [];
    }

    private function isDeclaredDependency(Module $moduleOfFile, Importable $import): bool
    {
        foreach ($moduleOfFile->dependencies as $dependency) {
            if ($dependency->namespace->isParentOf($import)) {
                return true;
            }
        }
        return false;
    }

    private function getModule(NamespaceName|ClassName|Importable $name): ?Module
    {
        foreach ($this->modules->modules as $module) {
            if ($module->namespace->isParentOf($name)) {
                return $module;
            }
        }
        return null;
    }

    private function isMarkedAsPublic(Importable $import): bool
    {
        foreach ($this->fileDefinitions as $definition) {
            foreach ($definition->classDefinitions as $classDefinition) {
                if ($classDefinition->className->isEqual($import)) {
                    return $classDefinition->isExposed;
                }
            }
        }

        return true;
    }

    /**
     * @return SingleDependency[]
     */
    private function listAllDependencies(): array
    {
        /** @var SingleDependency[] $allDependencies */
        $allDependencies = [];
        foreach ($this->modules->modules as $module) {
            foreach ($module->dependencies as $dependency) {
                if ($dependency instanceof Reference) {
                    $dependencyForReference = $this->findModuleForReference($dependency, $this->modules->modules);
                    if ($dependencyForReference === null) {
                        throw new PHPModulesException('Could not find module for reference ' . $dependency->namespace);
                    }
                    $dependency = $dependencyForReference;
                }
                $singleDependency = new SingleDependency($module, $dependency);
                $allDependencies[] = $singleDependency;
            }
        }
        return $allDependencies;
    }

    /**
     * @param Module $moduleOfNamespace
     * @param Module $moduleOfImport
     * @param SingleDependency[] $allDependencies
     * @return void
     */
    private function markUsed(Module $moduleOfNamespace, Module $moduleOfImport, array $allDependencies)
    {
        foreach ($allDependencies as $dependency) {
            if ($dependency->module === $moduleOfNamespace && $dependency->dependency === $moduleOfImport) {
                $dependency->isUsed = true;
            }
        }
    }

    /**
     * @param SingleDependency[] $allDependencies
     * @return Error[]
     */
    private function getErrorsFromUnusedDependencies(array $allDependencies): array
    {
        $errors = [];
        foreach ($allDependencies as $dependency) {
            // An unregistered dependency can never be marked as used, it is reported as unregistered instead
            if (!$dependency->isUsed && $this->isRegistered($dependency->dependency->namespace)) {
                $errors[] = new UnusedDependency($dependency->module, $dependency->dependency);
            }
        }

        return $errors;
    }

    /**
     * Modules that are defined, either in a definition file or as a dependency of a registered module,
     * but that are never registered with `Modules`.
     *
     * @return Error[]
     */
    private function getErrorsFromUnregisteredModules(): array
    {
        /** @var array<string, true> $reported */
        $reported = [];
        $errors = [];

        $parser = new ModuleDefinitionsParser();
        foreach ($this->modules->definitionFiles as $file) {
            foreach ($parser->parse($file) as $definedModule) {
                $namespace = (string)$definedModule->namespace;
                if (isset($reported[$namespace]) || $this->isRegistered($definedModule->namespace)) {
                    continue;
                }
                $reported[$namespace] = true;
                $errors[] = new UnregisteredModule($definedModule->namespace, $definedModule->file, $definedModule->line);
            }
        }

        foreach ($this->modules->modules as $module) {
            foreach ($module->dependencies as $dependency) {
                if (!$dependency instanceof Module) {
                    continue;
                }
                $namespace = (string)$dependency->namespace;
                if (isset($reported[$namespace]) || $this->isRegistered($dependency->namespace)) {
                    continue;
                }
                $reported[$namespace] = true;
                $errors[] = new UnregisteredModule($dependency->namespace, dependent: $module);
            }
        }

        return $errors;
    }

    private function isRegistered(NamespaceName $namespace): bool
    {
        foreach ($this->modules->modules as $module) {
            if ($module->namespace->isEqual($namespace)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param FileDefinition $definition
     * @return Module|null
     */
    private function findModule(FileDefinition $definition): ?Module
    {
        $moduleOfNamespace = $this->getModule($definition->namespaceName);
        if ($moduleOfNamespace === null) {
            foreach ($definition->classDefinitions as $classDefinition) {
                $moduleOfNamespace = $this->getModule($classDefinition->className);
                if ($moduleOfNamespace !== null) {
                    break;
                }
            }
        }
        return $moduleOfNamespace;
    }

    /**
     * Whether the import is a built-in of PHP or one of its extensions: a class, interface,
     * trait or enum (e.g. Closure, Countable, Throwable), a function or a constant.
     * These are part of the language, not of a module, so importing them is always allowed.
     */
    private function isInternalModule(Importable $import): bool
    {
        if ($import->type === Importable::TYPE_FUNCTION) {
            return $this->isInternalFunction((string)$import);
        }
        if ($import->type === Importable::TYPE_CONSTANT) {
            return $this->isInternalConstant((string)$import);
        }

        $name = (string)$import;

        // Internal symbols are always loaded, so never trigger the autoloader for user code
        if (class_exists($name, false) || interface_exists($name, false) || trait_exists($name, false)) {
            return (new ReflectionClass($name))->isInternal();
        }

        if (function_exists($name)) {
            return (new ReflectionFunction($name))->isInternal();
        }

        if (defined($name)) {
            $userConstants = get_defined_constants(true)['user'] ?? [];
            return !array_key_exists($name, $userConstants);
        }

        return false;
    }

    /**
     * Built-in functions such as `use function array_map;` are part of PHP, not of a module
     */
    private function isInternalFunction(string $name): bool
    {
        return function_exists($name) && (new ReflectionFunction($name))->isInternal();
    }

    /**
     * Built-in constants such as `use const PHP_EOL;` are part of PHP, not of a module
     */
    private function isInternalConstant(string $name): bool
    {
        foreach (get_defined_constants(true) as $extension => $constants) {
            if ($extension !== 'user' && array_key_exists($name, $constants)) {
                return true;
            }
        }
        return false;
    }

    private function isGloballyIgnored(Importable $import): bool
    {
        foreach (self::GLOBAL_IGNORED_NAMESPACES as $ignoredNamespace) {
            if (NamespaceName::fromString($ignoredNamespace)->isParentOf($import)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param Reference $dependency
     * @param Module[]|Reference[] $modules
     * @return Module|null
     */
    private function findModuleForReference(Reference $dependency, array $modules): ?Module
    {
        foreach ($modules as $module) {
            if ($module instanceof Module && $module->namespace->isEqual($dependency->namespace)) {
                return $module;
            }
        }

        return null;
    }
}
