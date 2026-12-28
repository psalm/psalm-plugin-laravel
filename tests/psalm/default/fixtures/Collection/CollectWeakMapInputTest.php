<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

$_weakMap = collect(new \WeakMap());
assertType('Collection<object, mixed>', $_weakMap); ;
