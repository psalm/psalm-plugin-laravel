--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;

$_weakMap = collect(new \WeakMap());
/** @psalm-check-type-exact $_weakMap = Collection<object, mixed> */;
--EXPECTF--
