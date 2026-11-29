--FILE--
<?php declare(strict_types=1);

use Illuminate\Routing\Route;

/**
 * KNOWN LIMITATION: a possibly-empty list unpack binds `TDomain` from the element type and misses the getter
 * branch (a sealed `array{0?: string}` did resolve both until Psalm 7.13.2, see
 * PaginatorFragmentUnpackKnownLimitation.phpt); Laravel 13.18+'s native conditional behaves identically.
 *
 * @param list<string> $args
 */
function domain_possibly_empty_unpack(Route $route, array $args): void
{
    $_result = $route->domain(...$args);
    /** @psalm-check-type-exact $_result = Illuminate\Routing\Route&static */
}
?>
--EXPECTF--
