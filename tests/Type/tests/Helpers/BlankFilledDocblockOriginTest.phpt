--FILE--
<?php declare(strict_types=1);

// A docblock type checked with `filled()` / `blank()` stays a docblock type, so a cast that guards
// against a wrong docblock is not reported as a plain `RedundantCast`.

/** @param array{value: string} $entry */
function blank_keeps_docblock_origin(array $entry): string
{
    if (blank($entry['value'])) {
        return '';
    }

    return (string) $entry['value'];
}

/** @param string $value */
function filled_keeps_docblock_origin($value): string
{
    return filled($value) ? (string) $value : '';
}
?>
--EXPECTF--
RedundantCastGivenDocblockType on line %d: Redundant cast (string) applied to string given docblock-provided type
RedundantCastGivenDocblockType on line %d: Redundant cast (string) applied to string given docblock-provided type
