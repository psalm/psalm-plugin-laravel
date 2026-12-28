<?php declare(strict_types=1);

use Illuminate\Support\Facades\App;
use function Psalm\Testing\assertType;

// Illuminate\Support\Facades\App declares a native, unconditional
// `@method static string|bool environment(...)` tag, which shadows the correctly-conditional
// Illuminate\Foundation\Application::environment() stub (list of names -> bool, no args ->
// string). That union leaked through App::environment() until the facade redeclared it as a
// REAL static method: a stub method replaces the vendor tag, so Psalm resolves its signature.

function environment_check_narrows_to_bool(): bool
{
    $result = App::environment(['production', 'testing']);
    assertType('bool', $result);

    return $result;
}

function environment_check_single_string_narrows_to_bool(): bool
{
    $result = App::environment('production');
    assertType('bool', $result);

    return $result;
}

function environment_get_narrows_to_string(): string
{
    $result = App::environment();
    assertType('string', $result);

    return $result;
}
?>
