<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Helpers;

use Psalm\LaravelPlugin\Internal\Arg;
use Psalm\LaravelPlugin\Internal\PossibleClosure;
use Psalm\Plugin\EventHandler\Event\FunctionReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\FunctionReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Union;

/**
 * `value($x)` returns `$x`, or the result of `$x` when it is a `\Closure`.
 *
 * Declines when any part of the argument may hide a closure of unknown return type (`\Closure`, `callable`, `object`),
 * so the stub gives `mixed`. A conditional return type cannot do this: Psalm decides it per union member, so
 * `string|\Closure` becomes `mixed|string` and its `string` half is reported on its own.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2730
 */
final class ValueHandler implements FunctionReturnTypeProviderInterface
{
    /**
     * @return list<lowercase-string>
     * @psalm-pure
     */
    #[\Override]
    public static function getFunctionIds(): array
    {
        return ['value'];
    }

    #[\Override]
    public static function getFunctionReturnType(FunctionReturnTypeProviderEvent $event): ?Union
    {
        $source = $event->getStatementsSource();
        $type = Arg::typeOf($event->getCallArgs(), $source, 0, 'value');

        if (!$type instanceof Union || $type->hasMixed()) {
            return null;
        }

        $values = $type->getAtomicTypes();
        $results = null;

        foreach ($values as $key => $atomic) {
            if (PossibleClosure::atomic($atomic)) {
                // what a generic closure returns depends on `...$args`
                $result = $atomic instanceof TClosure && $atomic->templates === null ? $atomic->return_type : null;

                if (!$result instanceof Union || $result->hasMixed()) {
                    return null;
                }

                $results = Type::combineUnionTypes($results, $result, $source->getCodebase());
                unset($values[$key]);
            }
        }

        // the argument's own union keeps its flags, such as the one of `@psalm-ignore-nullable-return`
        if (!$results instanceof Union) {
            return $type;
        }

        // the stub types a lone closure
        return $values === [] ? null : Type::combineUnionTypes($type->setTypes($values), $results, $source->getCodebase());
    }
}
