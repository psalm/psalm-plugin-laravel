<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

/**
 * `app.asset_url` is `env('ASSET_URL')` in the test app (pinned unset by the `psalm-tester` script of composer.json), so it is a null leaf.
 * Typing it `null` made guards on it contradictions (#1683).
 */
function config_null_leaf_string_guard(): void
{
    $_value = config('app.asset_url');
    assertType('mixed', $_value);
    if (is_string($_value) && $_value !== '') {
        echo $_value;
    }
}

function config_null_leaf_filled_guard(bool $enabled): bool
{
    return filled(config('app.asset_url')) && $enabled;
}

function config_null_leaf_elvis(): void
{
    $_hostname = config('app.asset_url') ?: 'fallback';
}
?>
