<?php declare(strict_types=1);

use Illuminate\Support\Str;
use function Psalm\Testing\assertType;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/717
 */

/** When $subject is a string, Str::replace() must return string, not string|string[]. */
function test_str_replace_with_string_subject(string $subject): void
{
    $_result = Str::replace('foo', 'bar', $subject);
    assertType('string', $_result);
}

/** When $subject is a string with array search/replace, must still return string. */
function test_str_replace_with_array_search_and_string_subject(string $subject): void
{
    $_result = Str::replace(['foo', 'baz'], ['bar', 'qux'], $subject);
    assertType('string', $_result);
}

/**
 * When $subject is array<int, string>, must return array<int, string> (key-preserving).
 * Exercises the non-Traversable array branch of the conditional return type.
 *
 * @param array<int, string> $subjects
 */
function test_str_replace_with_array_subject(array $subjects): void
{
    $_result = Str::replace('foo', 'bar', $subjects);
    assertType('array<int, string>', $_result);
}

/**
 * When $subject is a Traversable<int, string>, must return array<int, string>.
 *
 * @param \Traversable<int, string> $subjects
 */
function test_str_replace_with_traversable_subject(\Traversable $subjects): void
{
    $_result = Str::replace('foo', 'bar', $subjects);
    assertType('array<int, string>', $_result);
}

/** A literal subject must not survive the replacement. */
function test_str_replace_with_literal_subject(): void
{
    $_result = Str::replace('baz', 'laravel', 'foo bar baz');
    assertType('string', $_result);
}

/**
 * A replacement can empty the string, so non-empty-string must widen to string.
 *
 * @param non-empty-string $subject
 */
function test_str_replace_with_non_empty_string_subject(string $subject): void
{
    $_result = Str::replace('foo', '', $subject);
    assertType('string', $_result);
}

/**
 * The replaced value need not name a class anymore.
 *
 * @param class-string $subject
 */
function test_str_replace_with_class_string_subject(string $subject): void
{
    $_result = Str::replace('App', 'Domain', $subject);
    assertType('string', $_result);
}

/**
 * An array subject keeps its type, so a sealed shape keeps its keys.
 *
 * @param array{from: string, to: string} $subjects
 */
function test_str_replace_with_shape_subject(array $subjects): void
{
    $_result = Str::replace('foo', 'bar', $subjects);
    assertType('array{from: string, to: string}', $_result);
}
?>
