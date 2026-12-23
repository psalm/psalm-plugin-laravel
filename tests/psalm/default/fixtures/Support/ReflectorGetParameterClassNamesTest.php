<?php declare(strict_types=1);

use Illuminate\Support\Reflector;

/** @return list<string> */
function parameter_classes(\ReflectionParameter $parameter): array
{
                                                          
    $classes = Reflector::getParameterClassNames($parameter); \Psalm\Testing\assertType('list<string>', $classes);

    return $classes;
}
?>
