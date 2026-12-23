<?php declare(strict_types=1);

namespace App;

/**
 * A bare trans() call narrows to the concrete resolved Translator (not just
 * the Contracts\Translation\Translator interface it declares), so
 * concrete-only methods like has() resolve without UndefinedInterfaceMethod.
 */
$_translator = trans();
                                                                                

$_has = trans()->has('some.key'); \Psalm\Testing\assertType('\\Illuminate\\Translation\\Translator', $_translator);
                                           

// Literal-key resolution is untouched by the zero-arg narrowing.
$_literal = trans('any.literal.key'); \Psalm\Testing\assertType('bool', $_has);
                                                 

// Only the truly zero-arg form narrows; an explicit null key stays on the
// vendor docblock's conditional (Laravel branches on is_null($key), but the
// plugin narrows by argument count only).
$_nullKey = trans(null); \Psalm\Testing\assertType('string', $_literal);
                                                                                       

// A leading spread hides the argument count: an empty spread returns the
// translator, a non-empty one returns the lookup result. The sound union keeps
// the translator possibility that the vendor conditional would otherwise drop.
/** @psalm-var list{0?: string} $keys */
$keys = []; \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Translation\\Translator', $_nullKey);
$_transSpread = trans(...$keys);
                                                                                                   \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Translation\\Translator|string', $_transSpread);
?>
