<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Rules;

use Illuminate\Support\Arr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use Psalm\CodeLocation;
use Psalm\IssueBuffer;
use Psalm\LaravelPlugin\Handlers\Support\ArrKeyLookup;
use Psalm\LaravelPlugin\Issues\ArrKeyNotFound;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;

/**
 * Reports {@see ArrKeyNotFound} for `Arr::get()` / `Arr::pull()` with a string-literal key that cannot exist
 * in the sealed shape they are given, so the call always returns its default. Shares the lookup with
 * {@see \Psalm\LaravelPlugin\Handlers\Support\ArrGetHandler} through {@see ArrKeyLookup}.
 *
 * Diagnostic only, registered only when `findArrKeyNotFound` is on. Gated on the called method, not the
 * declaring one, so a subclass inheriting `pull()` (which resolves through an overridable `static::get()`) is
 * skipped. The message names neither method: `Arr::$method(...)` dispatches each literal name it may hold, and
 * one key deserves one report.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2345
 * @internal
 */
final class ArrKeyNotFoundHandler implements AfterMethodCallAnalysisInterface
{
    private const GET_METHOD_ID = Arr::class . '::get';

    private const PULL_METHOD_ID = Arr::class . '::pull';

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        // Fires for every analysed method call: bail on the cheapest check first.
        $methodId = $event->getMethodId();
        $pull = \strcasecmp($methodId, self::PULL_METHOD_ID) === 0;
        if (!$pull && \strcasecmp($methodId, self::GET_METHOD_ID) !== 0) {
            return;
        }

        $expr = $event->getExpr();
        if ($expr->isFirstClassCallable()) {
            return;
        }

        // `parent::pull()` in an `Arr` subclass resolves to `Arr::pull`, but its `static::get()` still binds to
        // the subclass. (`self::` and `static::` there already carry the subclass in the method id.)
        if ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->class->toLowerString() === 'parent') {
            return;
        }

        $bound = ArrKeyLookup::bindArgs(\array_values($expr->getArgs()), $pull);
        if ($bound === null) {
            return;
        }

        [$arrayArg, $keyArg] = $bound;
        $source = $event->getStatementsSource();
        $nodeTypeProvider = $source->getNodeTypeProvider();

        // The `$array` node keeps its pre-call type even after `pull()` overwrites the by-reference variable.
        $lookup = ArrKeyLookup::resolve(
            $nodeTypeProvider->getType($arrayArg->value),
            $nodeTypeProvider->getType($keyArg->value),
        );
        if (!$lookup instanceof ArrKeyLookup || !$lookup->isDefinitelyAbsent()) {
            return;
        }

        IssueBuffer::accepts(
            new ArrKeyNotFound(
                "Key '{$lookup->key}' does not exist in {$lookup->shape->getId()}, so the lookup always returns its default",
                new CodeLocation($source, $keyArg->value),
            ),
            $source->getSuppressedIssues(),
        );
    }
}
