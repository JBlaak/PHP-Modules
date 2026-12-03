<?php

namespace Unregistered\ModuleB;

use Unregistered\ModuleA\ClassA;

class ClassB
{
    public function run(ClassA $a): void
    {
        $a->run();
    }
}
