<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Helpers;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Name;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * `tap($value)->method()` returns `$value`, whatever `method()` returns.
 *
 * The stub types `tap($value)` as `$value`, not as `HigherOrderTapProxy`: the proxy accepts any call, so Psalm would
 * stop checking the method's existence, arguments, taint sinks, `@throws`, a nullable `$value` and dead code.
 * Not covered: a proxy kept in a variable, and `tap($value, null)`.
 * A result of the tapped class is left alone (`push()` widens its templates), so `map()` keeps its own type too.
 */
final class TapHandler implements AfterExpressionAnalysisInterface
{
    /** @inheritDoc */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();

        if (
            !$expr instanceof MethodCall
            || !$expr->var instanceof FuncCall
            || !$expr->var->name instanceof Name
            || $expr->var->name->toLowerString() !== 'tap'
            || $expr->isFirstClassCallable()
            || $expr->var->isFirstClassCallable()
        ) {
            return null;
        }

        $args = $expr->var->getArgs();

        if (\count($args) !== 1 || $args[0]->unpack) {
            return null;
        }

        $types = $event->getStatementsSource()->getNodeTypeProvider();
        $target = $types->getType($expr->var);

        if ($target instanceof Union && $target->hasObjectType()) {
            $builder = $target->getBuilder();
            $builder->removeType('null');
            $own = $types->getType($expr);
            $result = $own?->isSingleAtomic() ? $own->getSingleAtomic() : null;
            $tapped = $builder->isSingleAtomic() ? $builder->getSingleAtomic() : null;

            if ($result instanceof TNamedObject && $tapped instanceof TNamedObject && $result->value === $tapped->value) {
                return null;
            }

            $types->setType($expr, $builder->freeze());
        }

        return null;
    }
}
