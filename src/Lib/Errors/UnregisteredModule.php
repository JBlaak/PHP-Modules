<?php

namespace PhpModules\Lib\Errors;

use PhpModules\Lib\Domain\NamespaceName;
use PhpModules\Lib\Module;

class UnregisteredModule extends Error
{

    public function __construct(
        public NamespaceName $namespace,
        string               $file = 'modules.php',
        ?int                 $line = null,
        ?Module              $dependent = null,
    )
    {
        $message = 'Module `' . $this->namespace . '` is defined but not registered';
        if ($dependent !== null) {
            $message .= ', even though `' . $dependent->namespace . '` depends on it';
        }

        parent::__construct(
            $message . '. Add it to `Modules::register()`.',
            $file,
            $line,
        );
    }
}
