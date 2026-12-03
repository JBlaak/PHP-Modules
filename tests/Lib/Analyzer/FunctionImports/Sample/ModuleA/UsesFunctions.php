<?php

namespace Sample\ModuleA;

use function array_map;
use function count;
use function sprintf;
use function Sample\ModuleB\helper;
use const PHP_EOL;
use const Sample\ModuleB\SOME_CONSTANT;

class UsesFunctions
{
    /**
     * @param mixed[] $items
     */
    public function format(array $items): string
    {
        return sprintf('%d', count(array_map(fn($item) => helper($item), $items))) . SOME_CONSTANT . PHP_EOL;
    }
}
