<?php declare(strict_types=1);

use Illuminate\Support\Facades\App;

// Illuminate\Support\Facades\App declares a native, unconditional
// `@method static string|bool environment(...)` tag, which shadows the correctly-conditional
// Illuminate\Foundation\Application::environment() stub (list of names -> bool, no args ->
// string). That union leaked through App::environment() until the facade redeclared it as a
// REAL static method: FacadeStubPrecedenceHandler removes the shadowing pseudo-method after
// population, so Psalm resolves this native stub signature instead of the vendor annotation.

function environment_check_narrows_to_bool(): bool
{
                                                 
    $result = App::environment(['production', 'testing']); \Psalm\Testing\assertType('bool', $result);

    return $result;
}

function environment_check_single_string_narrows_to_bool(): bool
{
                                                 
    $result = App::environment('production'); \Psalm\Testing\assertType('bool', $result);

    return $result;
}

function environment_get_narrows_to_string(): string
{
                                                   
    $result = App::environment(); \Psalm\Testing\assertType('string', $result);

    return $result;
}
?>
