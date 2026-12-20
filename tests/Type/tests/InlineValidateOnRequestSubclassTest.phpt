--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * `validate()` and `validateWithBag()` are `@method` pseudo-methods of `Request`: the inline rules give
 * their result a shape on every subclass too, not only when the receiver is exactly `Request` or `FormRequest`.
 */
abstract class CustomRequest extends Request {}

class StoreRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => 'required|string'];
    }

    public function after(): void
    {
        $_data = $this->validate(['date' => 'required|date']);
        /** @psalm-check-type-exact $_data = array{date: string} */
    }
}

/** A grandchild inherits the pseudo-methods through its own parent. */
class ChildStoreRequest extends StoreRequest {}

/** `parent::validate()` from a grandchild reaches the inline rules through the intermediate subclass. */
abstract class BaseFormRequest extends FormRequest {}

class ParentCallFormRequest extends BaseFormRequest
{
    public function handle(): void
    {
        $_data = parent::validate(['name' => 'required|string']);
        /** @psalm-check-type-exact $_data = array{name: string} */

        $_bag = parent::validateWithBag('b', ['name' => 'required|string']);
        /** @psalm-check-type-exact $_bag = array{name: string} */
    }
}

abstract class ParentCallCustomRequest extends CustomRequest
{
    public function handle(): void
    {
        $_data = parent::validate(['name' => 'required|string']);
        /** @psalm-check-type-exact $_data = array{name: string} */

        $_bag = parent::validateWithBag('b', ['name' => 'required|string']);
        /** @psalm-check-type-exact $_bag = array{name: string} */
    }
}

/**
 * A real `validate()` is not Laravel's macro: its own return type stands, and `validateWithBag()`, which
 * returns `$this->validate($rules)`, gets no shape either.
 */
abstract class OwnValidateRequest extends Request
{
    public function validate(array $rules): int
    {
        return \count($rules);
    }
}

/**
 * A re-declared `@method` tag keeps its own type.
 *
 * @method list<string> validate(array $rules, mixed ...$params)
 */
abstract class DocumentedRequest extends Request {}

function subclasses(CustomRequest $custom, StoreRequest $form, ChildStoreRequest $child): void
{
    $_custom = $custom->validate(['date' => 'required|date']);
    /** @psalm-check-type-exact $_custom = array{date: string} */

    $_form = $form->validate(['date' => 'required|date']);
    /** @psalm-check-type-exact $_form = array{date: string} */

    $_child = $child->validate(['date' => 'required|date']);
    /** @psalm-check-type-exact $_child = array{date: string} */
}

function validateWithBag(Request $plain, FormRequest $base, CustomRequest $custom, StoreRequest $form): void
{
    $_plain = $plain->validateWithBag('login', ['email' => 'required|email']);
    /** @psalm-check-type-exact $_plain = array{email: string} */

    $_base = $base->validateWithBag('login', ['email' => 'required|email']);
    /** @psalm-check-type-exact $_base = array{email: string} */

    $_custom = $custom->validateWithBag('login', ['email' => 'required|email']);
    /** @psalm-check-type-exact $_custom = array{email: string} */

    $_named = $form->validateWithBag(rules: ['email' => 'required|email'], errorBag: 'login');
    /** @psalm-check-type-exact $_named = array{email: string} */
}

function ownValidate(OwnValidateRequest $request): void
{
    $_count = $request->validate(['date' => 'required|date']);
    /** @psalm-check-type-exact $_count = int */

    $_bag = $request->validateWithBag('login', ['email' => 'required|email']);
    /** @psalm-check-type-exact $_bag = array<array-key, mixed> */
}

function documentedValidate(DocumentedRequest $request): void
{
    $_list = $request->validate(['date' => 'required|date']);
    /** @psalm-check-type-exact $_list = list<string> */
}
?>
--EXPECTF--
