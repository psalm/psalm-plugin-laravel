<?php declare(strict_types=1);

// Missing translations via __() — should emit MissingTranslation
__('nonexistent.key'); // error: MissingTranslation "Translation key 'nonexistent.key' not found in language files"
__('auth.nonexistent'); // error: MissingTranslation "Translation key 'auth.nonexistent' not found in language files"

// Missing translations via trans() — should emit MissingTranslation
trans('messages.missing'); // error: MissingTranslation "Translation key 'messages.missing' not found in language files"

// A typo in the group is still reported under keys="short" (the shared opt-in config)
__('mesages.welcome'); // error: MissingTranslation "Translation key 'mesages.welcome' not found in language files"

// keys="short" skips sentence-style keys (whitespace), a trailing-period sentence and a bare word
__('Online courses - more coming up!');
__('Done.');
__('Dashboard');
trans('Dashboard');

// Existing translations — should return narrowed string type
$failed = __('auth.failed');
                                                         
echo $failed; \Psalm\Testing\assertType('non-empty-string', $failed);

$password = trans('auth.password');
                                                           
echo $password; \Psalm\Testing\assertType('non-empty-string', $password);

$throttle = __('auth.throttle');
                                                           
echo $throttle; \Psalm\Testing\assertType('non-empty-string', $throttle);

// Existing translations — array type (validation.between is an array in Laravel)
$between = __('validation.between');
                                                                           
print_r($between); \Psalm\Testing\assertType('non-empty-array<array-key, mixed>', $between);

// No arguments — should not emit
__();

// Namespaced package keys — should be skipped even if not found
__('package::file.key');
trans('notifications::email.greeting');

// Dynamic keys — should be skipped
$key = 'auth.failed';
__($key);
?>
