<?php declare(strict_types=1);

namespace App;

use Illuminate\Http\Request;
use function Psalm\Testing\assertType;

/**
 * Request::only()/except() come from Illuminate\Support\Traits\InteractsWithData
 * (re-used through Illuminate\Http\Concerns\InteractsWithInput). Both accept a
 * single array OR variadic string keys via func_get_args().
 *
 * Request::dump() lives on InteractsWithInput and also uses func_get_args().
 *
 * ValidatedInput re-declares only()/except(), so it needs its own coverage.
 */
function request_only_variadic(Request $request): void
{
    $_single = $request->only('email');

    $_variadic = $request->only('email', 'password', 'remember');
    assertType('array', $_single);

    $_array = $request->only(['email', 'password']);
    assertType('array', $_variadic);
    assertType('array', $_array);
}

function request_except_variadic(Request $request): void
{
    $_single = $request->except('password');

    $_variadic = $request->except('password', '_token', '_method');
    assertType('array', $_single);

    $_array = $request->except(['password', '_token']);
    assertType('array', $_variadic);
    assertType('array', $_array);
}

function validated_input_variadic(\Illuminate\Support\ValidatedInput $input): void
{
    $_only = $input->only('name', 'email');

    $_except = $input->except('name', 'email');
    assertType('array<string, mixed>', $_only);
    assertType('array<string, mixed>', $_except);
}

function request_dump_variadic(Request $request): void
{
    $_none = $request->dump();
    $_single = $request->dump('email');
    $_variadic = $request->dump('email', 'password');
    $_array = $request->dump(['email', 'password']);
}
?>
