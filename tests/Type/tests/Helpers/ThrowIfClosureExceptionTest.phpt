--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.34.0');
--FILE--
<?php declare(strict_types=1);

// Laravel 12.34+ calls a Closure `$exception` with `...$parameters` and throws the result, so the
// closure may return a Throwable, a class-string or a message, and take as many parameters as
// are forwarded. The conditional `never` return types of the common stub must survive the override.

class ThrowIfMyEx extends RuntimeException {}

final class ThrowIfInvokable
{
    public function __invoke(): RuntimeException
    {
        return new RuntimeException('x');
    }
}

function throw_if_make(): RuntimeException
{
    return new RuntimeException('x');
}

function throw_if_make_with_message(string $message): RuntimeException
{
    return new RuntimeException($message);
}

function throw_if_closure_no_params(bool $failed): void
{
    throw_if($failed, fn (): RuntimeException => new RuntimeException('x'));
}

function throw_if_closure_one_param(bool $failed): void
{
    throw_if($failed, fn (string $message): RuntimeException => new RuntimeException($message), 'msg');
}

function throw_if_closure_two_params(bool $failed): void
{
    throw_if($failed, fn (string $message, int $code): RuntimeException => new RuntimeException($message, $code), 'msg', 1);
}

function throw_unless_closure_one_param(bool $ok): void
{
    throw_unless($ok, fn (string $message): RuntimeException => new RuntimeException($message), 'msg');
}

function throw_if_closure_returns_class_string(bool $failed): void
{
    throw_if($failed, fn (): string => ThrowIfMyEx::class);
}

function throw_if_closure_returns_message(bool $failed): void
{
    throw_if($failed, fn (): string => 'message');
}

function throw_if_closure_returns_never(bool $failed): void
{
    throw_if($failed, function (): never {
        throw new LogicException('x');
    });
}

function throw_if_closure_returns_union(bool $failed): void
{
    throw_if($failed, fn (bool $logic): RuntimeException|LogicException => $logic ? new LogicException('x') : new RuntimeException('x'), $failed);
}

function throw_if_static_closure(bool $failed): void
{
    throw_if($failed, static fn (): RuntimeException => new RuntimeException('x'));
}

function throw_if_first_class_callable(bool $failed): void
{
    throw_if($failed, throw_if_make(...));
}

function throw_unless_first_class_callable_with_param(bool $ok): void
{
    throw_unless($ok, throw_if_make_with_message(...), 'msg');
}

// @todo-by >v7.49.0 drop the false ImplicitToStringCast from the expectation (https://github.com/vimeo/psalm/issues/18264)
/** @param RuntimeException|(\Closure(): RuntimeException) $exception */
function throw_if_throwable_or_closure_union(bool $failed, RuntimeException|\Closure $exception): void
{
    throw_if($failed, $exception);
}

// The shapes accepted before 12.34 stay accepted.
function throw_if_default_exception(bool $failed): void
{
    throw_if($failed);
}

function throw_if_message(bool $failed): void
{
    throw_if($failed, 'message');
}

function throw_if_class_string_with_parameters(bool $failed): void
{
    throw_if($failed, ThrowIfMyEx::class, 'message', 1);
}

function throw_if_throwable_instance(bool $failed): void
{
    throw_if($failed, new RuntimeException('x'));
}

final class ThrowIfCounter
{
    public int $count = 0;
}

// The closure runs before Laravel throws, so its effects count: a mutation-free caller may pass a pure
// closure but not one that writes a captured object.
/** @psalm-mutation-free */
function throw_if_mutation_free_with_pure_closure(bool $failed): void
{
    throw_if($failed, static fn (): RuntimeException => new RuntimeException('x'));
}

/** @psalm-mutation-free */
function throw_unless_mutation_free_with_pure_closure(bool $ok): void
{
    throw_unless($ok, static fn (): RuntimeException => new RuntimeException('x'));
}

/** @psalm-mutation-free */
function throw_if_mutation_free_with_impure_closure(bool $failed, ThrowIfCounter $counter): void
{
    throw_if($failed, function () use ($counter): RuntimeException {
        $counter->count++;

        return new RuntimeException('x');
    });
}

/** @psalm-mutation-free */
function throw_unless_mutation_free_with_impure_closure(bool $ok, ThrowIfCounter $counter): void
{
    throw_unless($ok, function () use ($counter): RuntimeException {
        $counter->count++;

        return new RuntimeException('x');
    });
}

// The closure result still feeds the common conditional return: a certainly-true condition is `never`.
function throw_if_true_with_closure_never(): never
{
    throw_if(true, fn (): RuntimeException => new RuntimeException('x'));
}

// A closure must still return something Laravel can throw.
function throw_if_closure_returning_int(bool $failed): void
{
    throw_if($failed, fn (): int => 1);
}

function throw_if_closure_returning_object(bool $failed): void
{
    throw_if($failed, fn (): stdClass => new stdClass());
}

function throw_unless_closure_returning_int(bool $ok): void
{
    throw_unless($ok, fn (): int => 1);
}

// Only a Closure is invoked: any other invokable object is not resolved.
function throw_if_invokable_object(bool $failed): void
{
    throw_if($failed, new ThrowIfInvokable());
}

function throw_unless_invokable_object(bool $ok): void
{
    throw_unless($ok, new ThrowIfInvokable());
}

function throw_if_int_exception(bool $failed): void
{
    throw_if($failed, 1);
}

function throw_if_array_exception(bool $failed): void
{
    throw_if($failed, []);
}
?>
--EXPECTF--
ImplicitToStringCast on line %d: Argument 2 of throw_if expects %s, but Closure[impure]():RuntimeException|RuntimeException provided with a __toString method
ImpureFunctionCall on line %d: The context is read-props but function call on throw_if requires read-props|write-props
ImpureFunctionCall on line %d: The context is read-props but function call on throw_unless requires read-props|write-props
InvalidArgument on line %d: Argument 2 of throw_if expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but Closure[pure]():1 provided
InvalidArgument on line %d: Argument 2 of throw_if expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but Closure[pure]():stdClass provided
InvalidArgument on line %d: Argument 2 of throw_unless expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but Closure[pure]():1 provided
ArgumentTypeCoercion on line %d: Argument 2 of throw_if expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but parent type callable[impure]():RuntimeException provided
ArgumentTypeCoercion on line %d: Argument 2 of throw_unless expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but parent type callable[impure]():RuntimeException provided
InvalidArgument on line %d: Argument 2 of throw_if expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but 1 provided
InvalidArgument on line %d: Argument 2 of throw_if expects Closure[impure](mixed...):(Throwable|string)|Throwable|string, but array<never, never> provided
