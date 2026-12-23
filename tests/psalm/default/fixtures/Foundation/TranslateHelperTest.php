<?php declare(strict_types=1);

// __() with a string literal key that exists in the app's language files
// returns a precise non-empty-string type (TranslationKeyHandler narrows it)
$_existing = __('auth.failed');
                                                            

// __() with a string literal key that does NOT exist in the app's language
// files falls through to TransHandler which returns string (dynamic fallback)
$_translated = __('messages.welcome'); \Psalm\Testing\assertType('non-empty-string', $_existing);
                                                    

// __() with no args returns null
$_null = __(); \Psalm\Testing\assertType('string', $_translated);
                                            

// __() with null key returns null
$_nullKey = __(null); \Psalm\Testing\assertType('null', $_null);
                                               

// trans() with a string literal key returns string (dynamic fallback)
$_trans = trans('messages.welcome'); \Psalm\Testing\assertType('null', $_nullKey);
                                               

// __() with a string variable key returns string (dynamic fallback)
$key = 'messages.welcome'; \Psalm\Testing\assertType('string', $_trans);
$_dynamicTrans = __($key);
                                                      

// __() with nullable key returns string|null
/** @var string|null $maybeKey */
$maybeKey = rand(0, 1) ? 'key' : null; \Psalm\Testing\assertType('string', $_dynamicTrans);
$_nullable = __($maybeKey);
                                                       

// trans() with no args narrows to the concrete resolved Translator
// (TranslationKeyHandler's zero-arg narrowing, not the stub's contract fallback)
$_translator = trans(); \Psalm\Testing\assertType('null|string', $_nullable);
                                                                                 \Psalm\Testing\assertType('\\Illuminate\\Translation\\Translator', $_translator);
?>
