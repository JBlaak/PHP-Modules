<?php

namespace PhpModules\Lib\Internal;

use PhpModules\Lib\Domain\NamespaceName;

/**
 * A `Module::create()` or `Module::strict()` call found in a modules definition file.
 */
class DefinedModule
{
    public function __construct(
        public NamespaceName $namespace,
        public string        $file,
        public int           $line,
    )
    {
    }
}
