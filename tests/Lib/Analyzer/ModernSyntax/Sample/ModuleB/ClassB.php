<?php

namespace Sample\ModuleB;

use Sample\ModuleA\ClassA;

class ClassB
{
    // PHP 8.4: asymmetric visibility and property hooks
    public private(set) string $name = '' {
        set(string $value) => strtoupper($value);
    }

    public ClassA $classA {
        get => new ClassA();
    }

    public function length(): int
    {
        // PHP 8.5: pipe operator, PHP 8.6: partial function application
        return $this->name |> str_pad(?, 10) |> strlen(...);
    }
}
