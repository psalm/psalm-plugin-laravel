<?php declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use function Psalm\Testing\assertType;

/**
 * Config::get() through the facade — should route through the Repository
 * method provider via Psalm's facade pipeline.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/752
 */

function facade_get_string_key(): void
{
    $_result = Config::get('app.name');
    assertType('string', $_result);
}

function facade_get_bool_key(): void
{
    $_result = Config::get('app.debug');
    assertType('bool', $_result);
}

function facade_get_missing_key_string_default(): void
{
    $_result = Config::get('foo.bar.nonexistent', 'fallback');
    assertType('string', $_result);
}

function facade_get_missing_key_no_default(): void
{
    $_result = Config::get('foo.bar.nonexistent');
    assertType('null', $_result);
}

function facade_get_dynamic_key_remains_mixed(string $key): void
{
    $_result = Config::get($key);
    assertType('mixed', $_result);
}
?>
