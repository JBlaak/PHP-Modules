<?php

namespace PhpModules\Lib\Internal;

use PhpModules\Lib\Domain\ClassDefinition;
use PhpModules\Lib\Domain\ClassName;
use PhpModules\Lib\Domain\FileDefinition;
use PhpModules\Lib\Domain\Importable;
use PhpModules\Attributes\Exposed;
use PhpModules\Lib\Domain\NamespaceName;
use PhpModules\Lib\Modules;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use SplFileInfo;

class DefinitionsGatherer
{
    public function __construct(private Modules $modules)
    {
    }

    /**
     * @return FileDefinition[]
     */
    public function gather(): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver());

        $recursiveIteratorIterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->modules->path));
        $regexIterator = new \RegexIterator($recursiveIteratorIterator, '/\.php$/');

        $definitions = [];

        /** @var SplFileInfo $file */
        foreach ($regexIterator as $file) {
            if ($this->isIgnored($file)) {
                continue;
            }

            $definitionCollector = new DefinitionCollector();
            $traverser->addVisitor($definitionCollector);

            $code = file_get_contents($file->getPathName());
            if ($code === false) {
                continue;
            }
            $stmts = $parser->parse($code);
            if ($stmts === null) {
                continue;
            }
            $traverser->traverse($stmts);

            $namespaceName = $definitionCollector->namespace?->name;
            if ($namespaceName !== null) {
                $namespace = NamespaceName::fromArray(explode('\\', $namespaceName->toString()));

                /** @var Importable[] $imports */
                $imports = [];
                foreach ($definitionCollector->imports as $import) {
                    $comment = $import->getDocComment()?->getText();
                    //Make sure comments starting with `//` are also included
                    if ($comment === null && count($import->getComments()) > 0) {
                        $comment = [];
                        foreach ($import->getComments() as $commentPart) {
                            $comment[] = $commentPart->getText();
                        }
                        $comment = implode("\n", $comment);
                    }
                    $type = match ($import->type) {
                        Node\Stmt\Use_::TYPE_FUNCTION => Importable::TYPE_FUNCTION,
                        Node\Stmt\Use_::TYPE_CONSTANT => Importable::TYPE_CONSTANT,
                        default => Importable::TYPE_CLASS,
                    };
                    foreach ($import->uses as $use) {
                        $imports[] = Importable::fromArray(
                            explode('\\', $use->name->toString()),
                            $use->getStartLine(),
                            $comment,
                            $type
                        );
                    }
                }

                /** @var ClassDefinition[] $classDefinitions */
                $classDefinitions = [];
                foreach ($definitionCollector->classes as $classStmt) {
                    if ($classStmt->name !== null) {
                        $classDefinition = new ClassDefinition(
                            ClassName::fromNamespaceAndClassName($namespace, $classStmt->name),
                            $this->hasExposedAttribute($classStmt)
                        );
                        $classDefinitions[] = $classDefinition;
                    }
                }

                foreach ($definitionCollector->enums as $enumStmt) {
                    if ($enumStmt->name !== null) {
                        $enumDefinition = new ClassDefinition(
                            ClassName::fromNamespaceAndClassName($namespace, $enumStmt->name),
                            $this->hasExposedAttribute($enumStmt),
                            true
                        );
                        $classDefinitions[] = $enumDefinition;
                    }
                }

                if (count($classDefinitions) === 0) {
                    continue;
                }

                $definitions[] = new FileDefinition(
                    $file,
                    $namespace,
                    $classDefinitions,
                    $imports
                );
            }

            $traverser->removeVisitor($definitionCollector);
        }

        return $definitions;
    }

    private function isIgnored(SplFileInfo $file): bool
    {
        foreach ($this->modules->ignoredFilenamePatterns as $ignoredFilenamePattern) {
            if (preg_match($ignoredFilenamePattern, $file->getBasename()) === 1) {
                return true;
            }
        }
        return false;
    }

    private function hasExposedAttribute(Node\Stmt\Class_|Node\Stmt\Enum_ $stmt): bool
    {
        foreach ($stmt->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                if ($attr->name->toString() === Exposed::class) {
                    return true;
                }
            }
        }
        return false;
    }

}
