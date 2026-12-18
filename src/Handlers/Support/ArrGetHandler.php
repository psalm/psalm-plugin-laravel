<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use Illuminate\Support\Arr;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use Psalm\Context;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Union;

/**
 * Narrows `Arr::get($array, $key, $default = null)` and `Arr::pull(&$array, $key, $default = null)`
 * when `$array` is a single known, sealed array shape and `$key` is a string literal, through
 * {@see ArrKeyLookup}. `Arr::pull()` is `get()` followed by `forget()`, so it shares the lookup.
 *
 * `Arr::get()` and `Arr::pull()` are not stubbed (no `Arr.phpstub` under `stubs/` declares them),
 * so without this handler Psalm falls back to reflection's plain `@return mixed`.
 *
 * After `Arr::pull($data, 'k')` the by-reference `$data` loses the key. Psalm itself overwrites the
 * variable with the declared `array` right after the arguments are analysed, so
 * {@see self::afterMethodCallAnalysis()} runs later and restores a shape. It handles a plain variable
 * and a literal top-level key only; a dot key (`forget()` unsets a nested leaf) and every other
 * receiver keep Psalm's `array`.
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

        $args = $event->getCallArgs();
        $bound = ArrKeyLookup::bindArgs($args);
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

        $defaultType = null;
        $defaultArg = ArgUtil::boundTo($args, 'default', 2);
        if ($defaultArg instanceof \PhpParser\Node\Arg) {
            $defaultType = $nodeTypeProvider->getType($defaultArg->value);
            if (!$defaultType instanceof Union) {
                return null;
            }

            foreach ($defaultType->getAtomicTypes() as $defaultAtomic) {
                if ($defaultAtomic instanceof TClosure || $defaultAtomic instanceof TCallable) {
                    // Laravel's value() helper invokes a Closure default (and a plain
                    // `callable` type may resolve to one at runtime) — its return type
                    // isn't reliably known here, so defer to the stub's default.
                    return null;
                }
            }
        }

        $default = $defaultType ?? Type::getNull();

        if ($lookup->isDefinitelyAbsent()) {
            return $default;
        }

        if ($lookup->maybeAbsent) {
            return Type::combineUnionTypes($lookup->value, $default, $source->getCodebase());
        }

        return $lookup->value;
    }

    /**
     * Runs after Psalm has overwritten the by-reference `$array` argument with the parameter's `array`.
     * The pre-call shape is still on the argument node, so the post-call shape is rebuilt from it.
     */
    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        // Fires for every analysed method call: bail on the cheapest check first.
        if (\strcasecmp($event->getDeclaringMethodId(), self::PULL_METHOD_ID) !== 0) {
            return;
        }

        $expr = $event->getExpr();
        if ($expr->isFirstClassCallable()) {
            return;
        }

        $args = \array_values($expr->getArgs());
        $bound = ArrKeyLookup::bindArgs($args);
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

        // The rewrite starts from the type recorded on the `$array` node, so another arg that can write the
        // variable (`Arr::pull($d, 'a', Arr::pull($d, 'b'))`, `..., $d = []`) could make it stale. Only args
        // that cannot have side effects keep it valid.
        foreach ($args as $arg) {
            if ($arg !== $arrayArg && !self::isSideEffectFree($arg->value)) {
                return;
            }
        }

        $varId = '$' . $variable->name;
        $context = $event->getContext();
        $current = $context->vars_in_scope[$varId] ?? null;
        if (!$current instanceof Union || self::isReference($context, $varId)) {
            return;
        }

        $nodeTypeProvider = $event->getStatementsSource()->getNodeTypeProvider();

        $before = $nodeTypeProvider->getType($variable);
        $lookup = ArrKeyLookup::resolve($before, $nodeTypeProvider->getType($keyArg->value));
        if (!$before instanceof Union || !$lookup instanceof ArrKeyLookup) {
            return;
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
     * whole key with `exists()` first and unsets it, so a present key (optional or not) is simply gone; only
     * an optional key that contains a dot may instead fall through to the dot walk. An absent key without a
     * dot is a no-op, while an absent dotted key may unset a nested leaf, which is not modelled.
     *
     * @psalm-pure
     */
    private static function withoutKey(Union $before, ArrKeyLookup $lookup): ?Union
    {
        $shape = $lookup->shape;
        $key = $lookup->key;
        $hasDot = \str_contains($key, '.');

        if (!\array_key_exists($key, $shape->properties)) {
            return $hasDot ? null : $before;
        }

        if ($hasDot && $shape->properties[$key]->possibly_undefined) {
            return null;
        }

        $properties = $shape->properties;
        unset($properties[$key]);

        if ($properties === []) {
            return Type::getEmptyArray();
        }

        return new Union([$shape->setProperties($properties)]);
    }

    /**
     * @psalm-capabilities read-props
     */
    private static function isSideEffectFree(Expr $expr): bool
    {
        return $expr instanceof Scalar\String_
            || $expr instanceof Scalar\Int_
            || $expr instanceof Scalar\Float_
            || $expr instanceof ConstFetch
            || $expr instanceof Variable && \is_string($expr->name)
            || $expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier;
    }

    /**
     * A variable bound by `=&`, `global`, `static`, or a by-reference parameter shares storage with
     * something Psalm tracks separately, so rewriting only its own entry could desynchronise the two.
     *
     * @psalm-mutation-free
     */
    private static function isReference(Context $context, string $varId): bool
    {
        return isset($context->references_in_scope[$varId])
            || isset($context->references_to_external_scope[$varId])
            || isset($context->references_possibly_bound_to[$varId])
            || \in_array($varId, $context->references_in_scope, true);
    }
}
