<?php

use PhpModules\Lib\Module;
use PhpModules\Lib\Modules;

$moduleA = Module::create('Unregistered\ModuleA');
$moduleB = Module::strict('Unregistered\ModuleB', [$moduleA]);
$forgotten = Module::create('Unregistered\Forgotten');
$alsoForgotten = \PhpModules\Lib\Module::strict('Unregistered\AlsoForgotten');

return Modules::builder(dirname(__DIR__) . '/Sample')
    ->register([$moduleA, $moduleB]);
