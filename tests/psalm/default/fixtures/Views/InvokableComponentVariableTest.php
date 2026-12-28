<?php declare(strict_types=1);

use Illuminate\View\InvokableComponentVariable;
use function Psalm\Testing\assertType;

/**
 * `TValue` is the wrapped closure's return type: what `Component::createVariableFromMethod()` hands a
 * view for a no-parameter public method.
 */
function invokable_component_variable_infers_from_its_closure(): void
{
    $variable = new InvokableComponentVariable(static fn(): int => 1);
    assertType('InvokableComponentVariable<1>', $variable);

    $_value = $variable();
    assertType('1', $_value);

    $_string = (string) $variable;
    assertType('string', $_string);
}

/** Laravel's constructor takes any `\Closure`: neither shape below is new trouble. */
function invokable_component_variable_accepts_any_closure(\Closure $untyped): void
{
    $_fromUntyped = new InvokableComponentVariable($untyped);
    assertType('InvokableComponentVariable<mixed>', $_fromUntyped);

    $_withParameter = new InvokableComponentVariable(static fn(int $x): int => $x);
    assertType('InvokableComponentVariable<int>', $_withParameter);
}

/** `call_user_func()` of a `void` closure returns `null`. */
function invokable_component_variable_of_a_void_closure(): void
{
    $variable = new InvokableComponentVariable(static function (): void {});
    $_value = $variable();
    assertType('null', $_value);
}

/** The stub keeps `__call` sealed: only the resolved value's own methods forward. */
function invokable_component_variable_unknown_methods_stay_sealed(): void
{
    $variable = new InvokableComponentVariable(static fn(): \stdClass => new \stdClass());
    $variable->missing(); // error: UndefinedMagicMethod "Magic method Illuminate\View\InvokableComponentVariable::missing does not exist"
}

/** `__get` forwards to the resolved value, so property reads are not an error: `{{ $user->name }}` in a view. */
function invokable_component_variable_property_reads_are_not_sealed(): void
{
    $variable = new InvokableComponentVariable(static fn(): \stdClass => new \stdClass());
    $_name = $variable->name;
    assertType('mixed', $_name);
}

final class InvokableComponentVariableUser
{
    public string $name = 'Ada';
}

/**
 * Property reads resolve through the templated `@mixin TValue` like method calls do, so a declared
 * property of the wrapped class is typed. A property only `__get` provides (an Eloquent attribute) stays
 * `mixed`, as it does on the model itself.
 *
 * @param InvokableComponentVariable<InvokableComponentVariableUser> $user
 * @param InvokableComponentVariable<\Illuminate\Database\Eloquent\Model> $model
 */
function invokable_component_variable_property_reads_resolve_through_the_mixin(InvokableComponentVariable $user, InvokableComponentVariable $model): void
{
    $_name = $user->name;
    assertType('string', $_name);

    $_attribute = $model->title;
    assertType('mixed', $_attribute);
}

/** @param InvokableComponentVariable<list<string>> $variable */
function invokable_component_variable_declared_with_its_type(InvokableComponentVariable $variable): void
{
    $_value = $variable();
    assertType('list<string>', $_value);
}

/** The bare class name stays valid: `TValue` is left open, so the call is mixed, as before. */
function invokable_component_variable_bare(InvokableComponentVariable $variable): void
{
    $_value = $variable();
    assertType('mixed|null', $_value);
}

final class InvokableComponentVariablePlan
{
    public function label(): string
    {
        return 'Pro';
    }
}

/**
 * `__call` forwards to the resolved value, so `@mixin TValue` types it. The wrapper's own methods win.
 *
 * @param InvokableComponentVariable<InvokableComponentVariablePlan> $plan
 * @param InvokableComponentVariable<\Illuminate\Support\Collection<int, InvokableComponentVariablePlan>> $plans
 */
function invokable_component_variable_forwards_method_calls(InvokableComponentVariable $plan, InvokableComponentVariable $plans): void
{
    $_label = $plan->label();
    assertType('string', $_label);

    $_count = $plans->count();
    assertType('int<0, max>', $_count);

    $_first = $plans->first();
    assertType('InvokableComponentVariablePlan|null', $_first);

    $_iterator = $plans->getIterator();
    assertType('ArrayIterator[write-props]<array-key, mixed>', $_iterator);
}

/** @param InvokableComponentVariable<string> $_variable */
function takes_invokable_component_variable_of_string(InvokableComponentVariable $_variable): void {}

function invokable_component_variable_is_covariant(): void
{
    /** @var InvokableComponentVariable<non-empty-string> $variable */
    $variable = new InvokableComponentVariable(static fn(): string => 'a');
    takes_invokable_component_variable_of_string($variable);
    takes_invokable_component_variable_of_string(new InvokableComponentVariable(static fn(): int => 1)); // error: InvalidArgument "Argument 1 of takes_invokable_component_variable_of_string expects Illuminate\View\InvokableComponentVariable<string>, but Illuminate\View\InvokableComponentVariable<1> provided"
}
?>
