<?php declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Contracts\Config\Repository as ConfigContract;
use function Psalm\Testing\assertType;

/**
 * Repository::get() return type narrowing — same dot-notation resolution as
 * config() helper. The Config facade routes here via Psalm's facade pipeline.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/752
 */

function repo_get_string_key(Repository $config): void
{
    $_result = $config->get('app.name');
    assertType('string', $_result);
}

function repo_get_bool_key(Repository $config): void
{
    $_result = $config->get('app.debug');
    assertType('bool', $_result);
}

function repo_get_missing_key_no_default(Repository $config): void
{
    $_result = $config->get('foo.bar.nonexistent');
    assertType('null', $_result);
}

function repo_get_missing_key_string_default(Repository $config): void
{
    $_result = $config->get('foo.bar.nonexistent', 'fallback');
    assertType('string', $_result);
}

function repo_get_missing_key_int_default(Repository $config): void
{
    $_result = $config->get('foo.bar.nonexistent', 42);
    assertType('int', $_result);
}

function repo_get_dynamic_key_remains_mixed(Repository $config, string $key): void
{
    $_result = $config->get($key);
    assertType('mixed', $_result);
}

function repo_get_via_contract(ConfigContract $config): void
{
    $_result = $config->get('app.name');
    assertType('string', $_result);
}

function repo_get_array_first_arg_defers_to_stub(Repository $config): void
{
    // Repository::get(array) is the multi-key form (getMany). The handler
    // returns null on array first-arg so the stub's signature wins.
    $_result = $config->get(['app.name', 'app.debug']);
    assertType('mixed', $_result);
}
?>
