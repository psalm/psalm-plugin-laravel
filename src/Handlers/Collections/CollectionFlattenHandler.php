<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use PhpParser\Node\Scalar\Int_;
use Psalm\Codebase;
use Psalm\Internal\TypeVisitor\TypeVariableResolver;
use Psalm\LaravelPlugin\Internal\Arg;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Internal\LateStatic;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Union;

/**
 * Narrows Collection::flatten() return type when the depth argument is a known literal.
 *
 * Laravel's flatten() docblock currently returns `static<int, mixed>`, which erases generic info.
 * This handler recovers TValue for the most common cases:
 *
 * - flatten(1) on Collection<K, Collection<K2, V>> or Collection<K, array<K2, V>> → Collection<int, V>
 * - collapse() on Collection<K, Collection<K2, V>> or Collection<K, array<K2, V>> → Collection<int, V>
 *
 * collapse() is semantically equivalent to flatten(1) — both unwrap one level of nesting.
 * For flatten() with unknown/infinite depth, defers to Psalm's default.
 * Note: flatten(0) is equivalent to flatten(INF) in Laravel, not a no-op.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/617
 * @internal
 */
final class CollectionFlattenHandler implements MethodReturnTypeProviderInterface
{
    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        // EloquentCollection is excluded: its flatten()/collapse() call $this->toBase(),
        // returning Support\Collection (not static), so the handler's `&static` would
        // be wrong. Also, TValue is constrained to Model, so nested collections can't occur.
        return [Collection::class, LazyCollection::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();

        // collapse() is always single-level — no depth argument needed
        $isSingleLevelFlatten = $method === 'collapse'
            || ($method === 'flatten' && self::extractLiteralDepth($event) === 1);

        if (!$isSingleLevelFlatten) {
            return null;
        }

        $templateTypeParameters = $event->getTemplateTypeParameters();
        if ($templateTypeParameters === null || \count($templateTypeParameters) < 2) {
            return null;
        }

        $codebase = $event->getSource()->getCodebase();
        // collect() leaves TValue (and an inner collection's) open as a Psalm type variable; read the types that reached it.
        $tValue = TypeVariableResolver::resolveTopLevel($templateTypeParameters[1], $codebase);
        $innerValue = self::extractInnerValue($tValue, $codebase);
        if (!$innerValue instanceof \Psalm\Type\Union) {
            return null;
        }

        $innerValue = TypeVariableResolver::resolveTopLevel($innerValue, $codebase);

        $className = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();

        $isStatic = !LateStatic::isPlainReceiver($event, $className);

        return new Union([
            (new TGenericObject($className, [Type::getInt(), $innerValue], is_static: $isStatic))->setIsStatic($isStatic, $isStatic),
        ]);
    }

    /**
     * Extract the literal integer depth from the first argument, if present.
     *
     * Returns null for: no arguments (= INF depth), non-literal expressions, non-int values.
     * @psalm-mutation-free
     */
    private static function extractLiteralDepth(MethodReturnTypeProviderEvent $event): ?int
    {
        // Missing arg means INF depth — can't narrow.
        $depthArg = Arg::nodeAt($event->getCallArgs(), 0);

        if ($depthArg instanceof Int_) {
            return $depthArg->value;
        }

        return null;
    }

    /**
     * Extract the value type from a collection-like or array-like TValue.
     *
     * Handles: Collection<K, V>, array<K, V>, array{...} (via getGenericValueType).
     * @psalm-mutation-free
     */
    private static function extractInnerValue(Union $tValue, Codebase $codebase): ?Union
    {
        if (!$tValue->isSingleAtomic()) {
            return null; // union TValue like Collection|array — too complex, bail
        }

        $atomic = $tValue->getSingleAtomic();

        // Collection<K, V>, LazyCollection<K, V>, or any Enumerable — extract V (index 1)
        if ($atomic instanceof TGenericObject && \count($atomic->type_params) >= 2 && ClassLineage::isA($codebase, $atomic->value, Enumerable::class)) {
            return $atomic->type_params[1];
        }

        // array<K, V> — extract V (index 1)
        if ($atomic instanceof TArray) {
            return $atomic->type_params[1];
        }

        // array{key: type, ...} — get the generic value type
        if ($atomic instanceof TKeyedArray) {
            return $atomic->getGenericValueType();
        }

        return null;
    }
}
