<?php declare(strict_types=1);

// `filled()` / `blank()` remove null from `mixed|null`, so only the mixed issues remain.

/** @param array<string, mixed> $data */
function filled_removes_null_from_mixed(array $data): int
{
    $x = $data['x'] ?? null; // error: MixedAssignment "Unable to determine the type that $x is being assigned to"

    if (filled($x)) {
        return strlen($x); // error: MixedArgument "Argument 1 of strlen cannot be mixed, expecting string"
    }

    return 0;
}

/** @param array<string, mixed> $data */
function blank_removes_null_from_mixed(array $data): int
{
    $x = $data['x'] ?? null; // error: MixedAssignment "Unable to determine the type that $x is being assigned to"

    if (blank($x)) {
        return 0;
    }

    return strlen($x); // error: MixedArgument "Argument 1 of strlen cannot be mixed, expecting string"
}
?>
