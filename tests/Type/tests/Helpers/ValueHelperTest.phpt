--FILE--
<?php declare(strict_types=1);

/** `value()` returns a non-Closure argument unchanged. */
function value_returns_string_argument(string $name): void
{
    $_string = value($name);
    /** @psalm-check-type-exact $_string = string */
}

function value_resolves_closure_with_argument(): void
{
    $_bool = value(static fn(\stdClass $row): bool => isset($row->id), new \stdClass());
    /** @psalm-check-type-exact $_bool = bool */
}

/** @param string|(Closure(): int) $union */
function value_splits_string_or_closure(string|\Closure $union): void
{
    $_union = value($union);
    /** @psalm-check-type-exact $_union = int|string */
}

/**
 * @template T
 * @param T|(Closure(): T) $default
 * @return T
 */
function value_in_generic_wrapper(mixed $default): mixed
{
    return value($default);
}

function value_of_bare_closure_is_mixed(\Closure $closure): void
{
    $_mixed = value($closure);
    /** @psalm-check-type-exact $_mixed = mixed */
}

/** @param (\Closure(): int)|null $c */
function value_of_nullable_closure(?\Closure $c): int
{
    return value($c) ?? 5;
}
?>
--EXPECTF--
