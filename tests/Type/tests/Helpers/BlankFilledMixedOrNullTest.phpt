--FILE--
<?php declare(strict_types=1);

// `filled()` / `blank()` remove null from `mixed|null`, so only the mixed issues remain.
// See https://github.com/vimeo/psalm/pull/18656.

/** @param array<string, mixed> $data */
function filled_removes_null_from_mixed(array $data): int
{
    $x = $data['x'] ?? null;

    if (filled($x)) {
        return strlen($x);
    }

    return 0;
}

/** @param array<string, mixed> $data */
function blank_removes_null_from_mixed(array $data): int
{
    $x = $data['x'] ?? null;

    if (blank($x)) {
        return 0;
    }

    return strlen($x);
}
?>
--EXPECTF--
MixedAssignment on line %d: Unable to determine the type that $x is being assigned to
MixedArgument on line %d: Argument 1 of strlen cannot be mixed, expecting string
MixedAssignment on line %d: Unable to determine the type that $x is being assigned to
MixedArgument on line %d: Argument 1 of strlen cannot be mixed, expecting string
