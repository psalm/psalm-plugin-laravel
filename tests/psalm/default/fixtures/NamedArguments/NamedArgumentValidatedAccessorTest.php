<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use function Psalm\Testing\assertType;

final class NamedArgumentUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'age' => 'required|integer',
            'nickname' => 'string',
        ];
    }

    public function inside(): void
    {
        // `$key` is the first parameter, not the first written argument
        $_input = $this->input(default: 'x', key: 'age');

        $_integer = $this->integer(default: 0, key: 'age');
        assertType('int|non-empty-string', $_input);

        $_inputInOrder = $this->input(key: 'age');
        assertType('int', $_integer);

        // No key: the default must not be read as the field name
        $_noKey = $this->input(default: 'age');
        assertType('int|numeric-string', $_inputInOrder);
        assertType('array<string, mixed>', $_noKey);
    }
}

function validated_with_reordered_named_arguments(NamedArgumentUserRequest $request): void
{
    $_withDefault = $request->validated(default: 0, key: 'age');

    $_keyOnly = $request->validated(key: 'name');
    assertType('0|int|numeric-string', $_withDefault);
    assertType('string', $_keyOnly);
}

function validated_with_closure_default(NamedArgumentUserRequest $request): void
{
    // Laravel calls a Closure default (`data_get()` -> `value()`) on an absent field: the default's type is not the closure
    $_named = $request->validated(default: fn (): int => 0, key: 'nickname');

    $_positional = $request->validated('nickname', fn (): int => 0);
    assertType('mixed', $_named);
    assertType('mixed', $_positional);
}

/** @param non-empty-list<string> $args */
function validated_with_spread(NamedArgumentUserRequest $request, array $args): void
{
    // The spread may supply the default, so the bare rule type is not provable
    $_spread = $request->validated('age', ...$args);
    assertType('mixed', $_spread);
}
?>
