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
                                                                    \Psalm\Testing\assertType('array{date: string}', $_data);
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
                                                                   

        $_bag = parent::validateWithBag('b', ['name' => 'required|string']); \Psalm\Testing\assertType('array{name: string}', $_data);
                                                                   \Psalm\Testing\assertType('array{name: string}', $_bag);
    }
}

abstract class ParentCallCustomRequest extends CustomRequest
{
    public function handle(): void
    {
        $_data = parent::validate(['name' => 'required|string']);
                                                                   

        $_bag = parent::validateWithBag('b', ['name' => 'required|string']); \Psalm\Testing\assertType('array{name: string}', $_data);
                                                                   \Psalm\Testing\assertType('array{name: string}', $_bag);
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
                                                                 

    $_form = $form->validate(['date' => 'required|date']); \Psalm\Testing\assertType('array{date: string}', $_custom);
                                                               

    $_child = $child->validate(['date' => 'required|date']); \Psalm\Testing\assertType('array{date: string}', $_form);
                                                                 \Psalm\Testing\assertType('array{date: string}', $_child);
}

function validateWithBag(Request $plain, FormRequest $base, CustomRequest $custom, StoreRequest $form): void
{
    $_plain = $plain->validateWithBag('login', ['email' => 'required|email']);
                                                                 

    $_base = $base->validateWithBag('login', ['email' => 'required|email']); \Psalm\Testing\assertType('array{email: string}', $_plain);
                                                                

    $_custom = $custom->validateWithBag('login', ['email' => 'required|email']); \Psalm\Testing\assertType('array{email: string}', $_base);
                                                                  

    $_named = $form->validateWithBag(rules: ['email' => 'required|email'], errorBag: 'login'); \Psalm\Testing\assertType('array{email: string}', $_custom);
                                                                  \Psalm\Testing\assertType('array{email: string}', $_named);
}

function ownValidate(OwnValidateRequest $request): void
{
    $_count = $request->validate(['date' => 'required|date']);
                                                

    $_bag = $request->validateWithBag('login', ['email' => 'required|email']); \Psalm\Testing\assertType('int', $_count);
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $_bag);
}

function documentedValidate(DocumentedRequest $request): void
{
    $_list = $request->validate(['date' => 'required|date']);
                                                         \Psalm\Testing\assertType('list<string>', $_list);
}
?>
