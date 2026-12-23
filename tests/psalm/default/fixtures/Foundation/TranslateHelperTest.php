<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

// __() with a string literal key that exists in the app's language files
// returns a precise non-empty-string type (TranslationKeyHandler narrows it)
$_existing = __('auth.failed');

// __() with a string literal key that does NOT exist in the app's language
// files falls through to TransHandler which returns string (dynamic fallback)
$_translated = __('messages.welcome');
assertType('non-empty-string', $_existing);

// __() with no args returns null
$_null = __();
assertType('string', $_translated);

// __() with null key returns null
$_nullKey = __(null);
assertType('null', $_null);

// trans() with a string literal key returns string (dynamic fallback)
$_trans = trans('messages.welcome');
assertType('null', $_nullKey);

// __() with a string variable key returns string (dynamic fallback)
$key = 'messages.welcome';
assertType('string', $_trans);
$_dynamicTrans = __($key);

// __() with nullable key returns string|null
/** @var string|null $maybeKey */
$maybeKey = rand(0, 1) ? 'key' : null;
assertType('string', $_dynamicTrans);
$_nullable = __($maybeKey);

// trans() with no args narrows to the concrete resolved Translator
// (TranslationKeyHandler's zero-arg narrowing, not the stub's contract fallback)
$_translator = trans();
assertType('null|string', $_nullable);
assertType('\\Illuminate\\Translation\\Translator', $_translator);
?>
