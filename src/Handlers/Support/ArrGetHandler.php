<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use Illuminate\Support\Arr;
use PhpParser\Node\Expr\Variable;
use Psalm\Context;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\PossibleClosure;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Union;

/**
 * Narrows `Arr::get($array, $key, $default = null)` and `Arr::pull(&$array, $key, $default = null)`
 * when `$array` is a single known, sealed array shape and `$key` is a string literal, through
 * {@see ArrKeyLookup}. `Arr::pull()` is `get()` followed by `forget()`, so it shares the lookup.
 *
 * `Arr::get()` and `Arr::pull()` are not stubbed (no `Arr.phpstub` under `stubs/` declares them),
 * so without this handler Psalm falls back to reflection's plain `@return mixed`.
 *
 * Only a call on `Arr` itself is narrowed: Psalm also asks this provider for a subclass that inherits the
 * method (passing the subclass as the called class), and `pull()` resolves through `static::get()`, which
 * that subclass may override.
 *
 * After `Arr::pull($data, 'k')` the by-reference `$data` loses the key. Psalm itself overwrites the
 * variable with the declared `array` right after the arguments are analysed, so
 * {@see self::afterMethodCallAnalysis()} runs later and restores a shape. It handles a plain variable
 * and a literal, non-integer top-level key only; a dot key (`forget()` unsets a nested leaf) and every
 * other receiver keep Psalm's `array`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1387
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2345
 * @internal
 */
final class ArrGetHandler implements MethodReturnTypeProviderInterface, AfterMethodCallAnalysisInterface
{
    private const PULL_METHOD_ID = Arr::class . '::pull';

    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [Arr::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $methodName = $event->getMethodNameLowercase();
        if ($methodName !== 'get' && $methodName !== 'pull') {
            return null;
        }

        $calledClass = $event->getCalledFqClasslikeName();
        if ($calledClass !== null && \strcasecmp($calledClass, Arr::class) !== 0) {
            return null;
        }

        $args = $event->getCallArgs();
        $bound = ArrKeyLookup::bindArgs($args, $methodName === 'pull');
        if ($bound === null) {
            return null;
        }

        $source = $event->getSource();
        $nodeTypeProvider = $source->getNodeTypeProvider();

        $lookup = ArrKeyLookup::resolve(
            $nodeTypeProvider->getType($bound[0]->value),
            $nodeTypeProvider->getType($bound[1]->value),
        );
        if (!$lookup instanceof ArrKeyLookup) {
            return null;
        }

        // A key that is always present is returned before Laravel ever looks at the default.
        if (!$lookup->maybeAbsent) {
            return $lookup->value;
        }

        $defaultType = null;
        $defaultArg = ArgUtil::boundTo($args, 'default', 2);
        if ($defaultArg instanceof \PhpParser\Node\Arg) {
            $defaultType = $nodeTypeProvider->getType($defaultArg->value);
            // Laravel's value() helper invokes a Closure default, whose result isn't reliably known here.
            if (!$defaultType instanceof Union || PossibleClosure::union($defaultType)) {
                return null;
            }
        }

        $default = $defaultType ?? Type::getNull();

        if ($lookup->isDefinitelyAbsent()) {
            return $default;
        }

        return Type::combineUnionTypes($lookup->value, $default, $source->getCodebase());
    }

    /**
     * Runs after Psalm has overwritten the by-reference `$array` argument with the parameter's `array`.
     * The pre-call shape is still on the argument node, so the post-call shape is rebuilt from it.
     */
    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        // Fires for every analysed method call: bail on the cheapest check first. The called method, not the
        // declaring one: a subclass inheriting `pull()` may override the `forget()` it calls through `static::`.
        if (\strcasecmp($event->getMethodId(), self::PULL_METHOD_ID) !== 0) {
            return;
        }

        $expr = $event->getExpr();
        if ($expr->isFirstClassCallable()) {
            return;
        }

        if (ArrKeyLookup::isParentCall($expr)) {
            return;
        }

        $args = \array_values($expr->getArgs());
        $bound = ArrKeyLookup::bindArgs($args, true);
        if ($bound === null) {
            return;
        }

        [$arrayArg, $keyArg] = $bound;
        $variable = $arrayArg->value;
        // Only a plain variable: a property or array-item receiver is also written back to its
        // owner by Psalm, and narrowing a typed property below its declared type is not modelled here.
        if (!$variable instanceof Variable || !\is_string($variable->name)) {
            return;
        }

        $varId = '$' . $variable->name;
        $context = $event->getContext();
        $current = $context->vars_in_scope[$varId] ?? null;
        $source = $event->getStatementsSource();
        if (!$current instanceof Union || self::isReference($source, $context, $varId)) {
            return;
        }

        $nodeTypeProvider = $source->getNodeTypeProvider();

        $before = $nodeTypeProvider->getType($variable);
        $lookup = ArrKeyLookup::resolve($before, $nodeTypeProvider->getType($keyArg->value));
        if (!$before instanceof Union || !$lookup instanceof ArrKeyLookup) {
            return;
        }

        // On a miss Laravel calls `value($default)` before `forget()`, and a Closure default may write the
        // variable it captured by reference.
        if ($lookup->maybeAbsent) {
            $defaultArg = ArgUtil::boundTo($args, 'default', 2);
            $defaultType = $defaultArg instanceof \PhpParser\Node\Arg ? $nodeTypeProvider->getType($defaultArg->value) : null;
            if (
                $defaultArg instanceof \PhpParser\Node\Arg
                && (!$defaultType instanceof Union || $defaultType->hasMixed() || PossibleClosure::union($defaultType))
            ) {
                return;
            }
        }

        $after = self::withoutKey($before, $lookup);
        if (!$after instanceof Union) {
            return;
        }

        // Keep the data-flow parents Psalm attached to the out type.
        $context->vars_in_scope[$varId] = $after->setParentNodes($current->parent_nodes);
    }

    /**
     * What `Arr::forget($array, $key)` leaves behind, or null when it cannot be told. `forget()` checks the
     * whole key with `exists()` first and unsets it, so a present key (optional or not) is simply gone: an
     * optional dotted key, which may instead fall through to the dot walk, never gets here (`ArrKeyLookup`
     * declines it). An absent key without a dot is a no-op, while an absent dotted key may unset a nested
     * leaf, which is not modelled.
     *
     * An integer-like key (PHP stores `'1'` as `1`) declines: `unset()` keeps the next append index past the
     * removed key, which a rebuilt shape cannot express. The remaining keys are rebuilt as a fresh shape, as
     * Psalm's own `unset()` does, so no non-empty or callable guarantee of the old array carries over.
     *
     * @psalm-pure
     */
    private static function withoutKey(Union $before, ArrKeyLookup $lookup): ?Union
    {
        $key = $lookup->key;
        if ((string) (int) $key === $key) {
            return null;
        }

        $properties = $lookup->shape->properties;
        if (!\array_key_exists($key, $properties)) {
            return \str_contains($key, '.') ? null : $before;
        }

        unset($properties[$key]);

        if ($properties === []) {
            return Type::getEmptyArray();
        }

        return new Union([TKeyedArray::make($properties)]);
    }

    /**
     * A variable bound by `=&`, `global`, `static`, or a by-reference parameter shares storage with
     * something Psalm tracks separately, so rewriting only its own entry could desynchronise the two.
     * A static local is marked on the analyzer only, not on the context.
     *
     * @psalm-capabilities read-props
     */
    private static function isReference(StatementsSource $source, Context $context, string $varId): bool
    {
        return isset($context->references_in_scope[$varId])
            || isset($context->references_to_external_scope[$varId])
            || isset($context->references_possibly_bound_to[$varId])
            || \in_array($varId, $context->references_in_scope, true)
            || ($source instanceof StatementsAnalyzer && isset($source->byref_uses[$varId]));
    }
}
