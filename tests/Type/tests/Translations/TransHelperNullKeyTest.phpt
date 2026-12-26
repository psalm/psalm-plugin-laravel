--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('14.0.0');
--FILE--
<?php declare(strict_types=1);

namespace App;

// Only the truly zero-arg form narrows; an explicit null key stays on the
// vendor docblock's conditional, the contract before Laravel 14 (Laravel branches on is_null($key), but the
// plugin narrows by argument count only).
$_nullKey = trans(null);
/** @psalm-check-type-exact $_nullKey = \Illuminate\Contracts\Translation\Translator */
--EXPECTF--
