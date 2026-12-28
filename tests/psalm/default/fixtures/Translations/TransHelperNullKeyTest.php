<?php
// psalm-tester: requires laravel/framework <14.0.0
declare(strict_types=1);

namespace App;

use function Psalm\Testing\assertType;

// Only the truly zero-arg form narrows; an explicit null key stays on the
// vendor docblock's conditional, the contract before Laravel 14 (Laravel branches on is_null($key), but the
// plugin narrows by argument count only).
$_nullKey = trans(null);
assertType('\Illuminate\Contracts\Translation\Translator', $_nullKey);
