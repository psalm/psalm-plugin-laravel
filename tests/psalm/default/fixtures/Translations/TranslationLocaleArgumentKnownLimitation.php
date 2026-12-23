<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

/**
 * KNOWN LIMITATION — an explicit `$locale` or `$fallback` still narrows against the booted
 * translator's default locale. A key that is a string there could in principle be a group (array)
 * in another locale; accepted because translation files share one structure across locales and a
 * missing key resolves to the key itself. Declining instead reported every
 * `'<p>' . trans('a.b', [], $locale)` on real projects. See the docblock on
 * `TranslationKeyHandler::resolveKeyArgReturnType()`.
 */

function seed_page(string $locale): string
{
    return '<div>' . trans('some.unresolvable.literal.key', [], $locale) . '</div>';
}

function section_label(string $locale): string
{
    return __('some.unresolvable.literal.key', [], $locale);
}

$_localePositional = app('translator')->get('some.unresolvable.literal.key', [], 'fr');

$_localeNamed = app('translator')->get('some.unresolvable.literal.key', locale: 'fr');
assertType('string', $_localePositional);

$_fallbackNamed = app('translator')->get('some.unresolvable.literal.key', fallback: false);
assertType('string', $_localeNamed);
assertType('string', $_fallbackNamed);
?>
