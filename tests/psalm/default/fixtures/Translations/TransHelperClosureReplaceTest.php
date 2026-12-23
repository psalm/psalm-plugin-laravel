<?php declare(strict_types=1);

namespace App;

use function Psalm\Testing\assertType;

/**
 * __()'s $replace accepts a Closure value (Translator::makeReplacements()
 * branches on instanceof Closure and calls it with the matched inner text),
 * not just scalar|null.
 */
$_closureReplace = __('some.key', ['name' => fn (string $matched): string => strtoupper($matched)]);

// A plain scalar value is still accepted alongside Closure values.
$_scalarReplace = __('some.key', ['name' => 'value']);
assertType('string', $_closureReplace);

// Literal-key return type is unaffected by the $replace shape.
$_nullKey = __(null, ['name' => fn (string $matched): string => $matched]);
assertType('string', $_scalarReplace);
assertType('null', $_nullKey);
?>
