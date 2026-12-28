<?php declare(strict_types=1);

namespace TaintedNamedArgumentSelfDispatchedValueSurvives;

/** @psalm-taint-source input */
function tainted(): string { return 'attacker'; }

function outer(mixed ...$rest): int { return \count($rest); }

final class Runner
{
    public function run(string ...$rest): int { return \count($rest); }
}

/**
 * The value of a variadic-bound named argument is itself the subject of a sink Psalm dispatches
 * `AddRemoveTaintsEvent` against (`eval`, `include`, a dynamic callee, `new $class`). Recording
 * it would erase that genuine `TaintedEval`/`TaintedInclude`/`TaintedCallable`.
 */
function selfDispatchedValues(): void
{
    $fn = tainted();
    $class = tainted();
    $path = tainted();

    $_ = outer(label: eval(tainted())); // error: TaintedEval "Detected tainted code passed to eval or similar"
    $_ = outer(label: include $path); // error: UnresolvableInclude "Cannot resolve the given expression to a file path", TaintedInclude "Detected tainted code passed to include or similar"
    $_ = outer(label: $fn()); // error: TaintedCallable "Detected tainted text"
    $_ = outer(label: new $class()); // error: InvalidStringClass "String cannot be used as a class", TaintedCallable "Detected tainted text"
}

/** `$runner->run(...)` is a first-class callable: `getArgs()` throws, so the handler must decline. */
function firstClassCallableDoesNotCrash(Runner $runner): void
{
    $run = $runner->run(...);
    $run(zzz: 'x');
}
?>
