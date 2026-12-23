<?php declare(strict_types=1);

use Illuminate\Support\Reflector;
use function Psalm\Testing\assertType;

/** @return list<string> */
function parameter_classes(\ReflectionParameter $parameter): array
{
    $classes = Reflector::getParameterClassNames($parameter);
    assertType('list<string>', $classes);

    return $classes;
}
?>
