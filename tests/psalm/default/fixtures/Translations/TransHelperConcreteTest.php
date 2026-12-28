<?php declare(strict_types=1);

namespace App;

use function Psalm\Testing\assertType;

/**
 * A bare trans() call narrows to the concrete resolved Translator (not just
 * the Contracts\Translation\Translator interface it declares), so
 * concrete-only methods like has() resolve without UndefinedInterfaceMethod.
 */
$_translator = trans();
assertType('\Illuminate\Translation\Translator', $_translator);

$_has = trans()->has('some.key');
assertType('bool', $_has);

// Literal-key resolution is untouched by the zero-arg narrowing.
$_literal = trans('any.literal.key');
assertType('string', $_literal);

// A leading spread hides the argument count: an empty spread returns the
// translator, a non-empty one returns the lookup result. The sound union keeps
// the translator possibility that the vendor conditional would otherwise drop.
/** @psalm-var list{0?: string} $keys */
$keys = [];
$_transSpread = trans(...$keys);
assertType('\Illuminate\Contracts\Translation\Translator|string', $_transSpread);
?>
