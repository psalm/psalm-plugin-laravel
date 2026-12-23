<?php declare(strict_types=1);

use Illuminate\Support\Collection;

$_weakMap = collect(new \WeakMap());
                                                                     \Psalm\Testing\assertType('Collection<object, mixed>', $_weakMap);;
