<?php

namespace PhpModules\Lib\Internal;

use PhpModules\Lib\Domain\NamespaceName;
use PhpModules\Lib\Module;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/**
 * Finds the modules a definition file (e.g. `modules.php`) defines by looking for `Module::create('...')`
 * and `Module::strict('...')` calls with a literal namespace.
 */
class ModuleDefinitionsParser
{
    private const FACTORY_METHODS = ['create', 'strict'];

    /**
     * @return DefinedModule[]
     */
    public function parse(string $file): array
    {
        $code = @file_get_contents($file);
        if ($code === false) {
            return [];
        }
        $stmts = (new ParserFactory)->createForNewestSupportedVersion()->parse($code);
        if ($stmts === null) {
            return [];
        }

        $collector = new class extends NodeVisitorAbstract {
            /** @var Node\Expr\StaticCall[] */
            public array $calls = [];

            public function leaveNode(Node $node)
            {
                if ($node instanceof Node\Expr\StaticCall) {
                    $this->calls[] = $node;
                }
                return null;
            }
        };

        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver());
        $traverser->addVisitor($collector);
        $traverser->traverse($stmts);

        $definedModules = [];
        foreach ($collector->calls as $call) {
            if (!$call->class instanceof Node\Name || ltrim($call->class->toString(), '\\') !== Module::class) {
                continue;
            }
            if (!$call->name instanceof Node\Identifier || !in_array($call->name->toLowerString(), self::FACTORY_METHODS, true)) {
                continue;
            }
            $firstArgument = $call->args[0] ?? null;
            if (!$firstArgument instanceof Node\Arg || !$firstArgument->value instanceof Node\Scalar\String_) {
                continue;
            }
            $definedModules[] = new DefinedModule(
                NamespaceName::fromString($firstArgument->value->value),
                $file,
                $call->getStartLine(),
            );
        }

        return $definedModules;
    }
}
