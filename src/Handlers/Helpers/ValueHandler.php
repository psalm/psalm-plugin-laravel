<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Helpers;

use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\TypeVisitor\ContainsTypeVariableVisitor;
use Psalm\LaravelPlugin\Internal\Arg;
use Psalm\LaravelPlugin\Internal\PossibleClosure;
use Psalm\Plugin\EventHandler\Event\FunctionReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\FunctionReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TTemplateIndexedAccess;
use Psalm\Type\Atomic\TTemplateValueOf;
use Psalm\Type\Atomic\TVoid;
use Psalm\Type\Union;

/**
 * `value($x)` returns `$x`, or the result of `$x` when it is a `\Closure`.
 *
 * Declines when any part of the argument may hide a closure of unknown return type (`\Closure`, `callable`, `object`),
 * and the stub answers as before. A conditional return type cannot do this: Psalm decides it per union member, so
 * `string|\Closure` becomes `mixed|string` and its `string` half is reported on its own.
 * `value('trim')` and `value(new Invokable())` stay `mixed`: Psalm types these nodes as a callable first.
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
        $arg = Arg::boundTo($event->getCallArgs(), 'value', 0);
        // not from the node type provider: it closes the type variables of a `new` object, which later calls still widen
        $type = $arg?->unpack === false && $source instanceof StatementsAnalyzer ? $source->node_data->getType($arg->value) : null;

        if (!$type instanceof Union || $type->hasMixed() || (new ContainsTypeVariableVisitor())->isIn($type)) {
            return null;
        }

        $values = $type->getAtomicTypes();
        $results = null;

        foreach ($values as $key => $atomic) {
            if (PossibleClosure::atomic($atomic) || $atomic instanceof TTemplateIndexedAccess || $atomic instanceof TTemplateValueOf || $atomic instanceof TVoid) {
                // what a generic closure returns depends on `...$args`
                $result = $atomic instanceof TClosure && $atomic->templates === null ? $atomic->return_type : null;

                if (!$result instanceof Union || $result->hasMixed()) {
                    return null;
                }

                $results = Type::combineUnionTypes($results, $result, $source->getCodebase());
                unset($values[$key]);
            }
        }

        // the argument's own union keeps its flags, such as the one of `@psalm-ignore-nullable-return`, but is no reference
        if (!$results instanceof Union) {
            return $type->setByRef(false);
        }

        // the stub types a lone closure
        return $values === [] ? null : Type::combineUnionTypes($type->setTypes($values), $results, $source->getCodebase())->setByRef(false);
    }
}
