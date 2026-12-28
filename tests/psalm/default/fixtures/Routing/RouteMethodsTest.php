<?php declare(strict_types=1);

use Illuminate\Routing\Route;
use function Psalm\Testing\assertType;

/** @return array<string> */
function route_verbs(Route $route): array
{
    $methods = $route->methods();
    assertType('array<array-key, string>', $methods);

    return $methods;
}
?>
