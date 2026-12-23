<?php declare(strict_types=1);

use Illuminate\Routing\Route;

/** @return array<string> */
function route_verbs(Route $route): array
{
                                                                      
    $methods = $route->methods(); \Psalm\Testing\assertType('array<array-key, string>', $methods);

    return $methods;
}
?>
