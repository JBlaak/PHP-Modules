<?php

namespace Sample\ModuleA;

use ArrayAccess;
use Closure;
use Countable;
use DateTimeInterface;
use RuntimeException;
use Stringable;
use Throwable;
use function strlen;
use const PHP_EOL;

/**
 * Imports built-in classes, interfaces, functions and constants of PHP, none of which are modules
 */
class BuiltIns implements Countable, Stringable
{
    /**
     * @param ArrayAccess<string, mixed> $values
     */
    public function format(Closure $callback, ArrayAccess $values, DateTimeInterface $at): string
    {
        return $callback($values, $at->format('c'));
    }

    public function count(): int
    {
        return strlen(PHP_EOL);
    }

    public function __toString(): string
    {
        return PHP_EOL;
    }

    public function fail(): Throwable
    {
        return new RuntimeException();
    }
}
