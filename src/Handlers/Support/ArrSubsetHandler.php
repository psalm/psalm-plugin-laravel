<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use Illuminate\Support\Arr;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralFloat;
use Psalm\Type\Atomic\TTrue;
use Psalm\Type\Union;

/**
 * Keeps a sealed array SHAPE through `Arr::except()`, `Arr::only()`, `Arr::exceptValues()` and
 * `Arr::onlyValues()`. The generic stubs type these as `array<TKey, TValue>`, which flattens
 * `array{age: int, name: string}` into `array<'age'|'name', int|string>`; this provider answers first for the
 * shape and leaves everything else to the stub (a decline returns null).
 *
 * - `except()` / `only()` with literal keys (one string/int literal, or a sealed array of them) remove or keep
 *   exactly those shape keys. An int-like string is the int key PHP stores it as, an absent key is ignored, and
 *   a result that lost a key is no longer a list.
 * - Any other keys, and `exceptValues()` / `onlyValues()`, keep the shape with every key optional, which holds
 *   whichever subset remains. A dot key among non-literal keys may remove a nested element (`forget()`), a gap
 *   the stub shares (see ArrExceptDotKeyKnownLimitation.phpt).
 *
 * Declines: a subclass, `parent::` or `static::` call (`except()` runs through `static::forget()`), an unpacked
 * argument, an array that is not ONE sealed shape (unsealed, or a union of shapes), a float or bool key literal,
 * and for `except()` a dotted literal key that is not a present shape key, because `forget()` then walks into
 * nested arrays.
 *
 * @internal
 */
final class ArrSubsetHandler implements MethodReturnTypeProviderInterface
{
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
        $method = $event->getMethodNameLowercase();
        if (!\in_array($method, ['except', 'only', 'exceptvalues', 'onlyvalues'], true)) {
            return null;
        }

        $calledClass = $event->getCalledFqClasslikeName();
        if (($calledClass !== null && \strcasecmp($calledClass, Arr::class) !== 0) || ArrKeyLookup::isParentCall($event->getStmt())) {
            return null;
        }

        $args = $event->getCallArgs();
        if (ArgUtil::hasUnpack($args)) {
            return null;
        }

        $arrayArg = ArgUtil::boundTo($args, 'array', 0);
        if (!$arrayArg instanceof \PhpParser\Node\Arg) {
            return null;
        }

        $nodeTypeProvider = $event->getSource()->getNodeTypeProvider();
        $shape = ArrKeyLookup::asSealedKeyedArray($nodeTypeProvider->getType($arrayArg->value));
        // A union of shapes is one TKeyedArray with combined, mostly optional keys: keeping it would drop what
        // tells the members apart.
        if (!$shape instanceof TKeyedArray || $shape->hasDisjointMembers()) {
            return null;
        }

        if ($method === 'exceptvalues' || $method === 'onlyvalues') {
            return self::withEveryKeyOptional($shape);
        }

        $keysArg = ArgUtil::boundTo($args, 'keys', 1);
        $keysType = $keysArg instanceof \PhpParser\Node\Arg ? $nodeTypeProvider->getType($keysArg->value) : null;
        if (!$keysType instanceof Union || self::hasFloatOrBoolLiteral($keysType)) {
            return null;
        }

        $keys = self::literalKeys($keysType);
        if ($keys === null) {
            return self::withEveryKeyOptional($shape);
        }

        $isExcept = $method === 'except';
        if ($isExcept && self::hasDottedKeyThatMayWalk($shape, $keys)) {
            return null;
        }

        $flipped = \array_flip($keys);
        $properties = $isExcept
            ? \array_diff_key($shape->properties, $flipped)
            : \array_intersect_key($shape->properties, $flipped);

        if ($properties === []) {
            return Type::getEmptyArray();
        }

        return new Union([TKeyedArray::make($properties, null, null, $shape->is_list && \count($properties) === \count($shape->properties))]);
    }

    /**
     * Any subset of the shape's keys may remain, so every key becomes optional and the result is no list.
     *
     * @psalm-pure
     */
    private static function withEveryKeyOptional(TKeyedArray $shape): Union
    {
        $properties = [];
        foreach ($shape->properties as $key => $type) {
            $properties[$key] = $type->setPossiblyUndefined(true);
        }

        return new Union([TKeyedArray::make($properties)]);
    }

    /**
     * The literal keys of a `$keys` argument, in PHP's stored form (`'1'` is the int key `1`), or null when they
     * are not all known: a single string/int literal, or a sealed array whose every element is one.
     *
     * @return ?list<int|string>
     * @psalm-pure
     */
    private static function literalKeys(Union $type): ?array
    {
        if (!$type->isSingleAtomic()) {
            return null;
        }

        $single = self::literalKey($type);
        if ($single !== null) {
            return [$single];
        }

        $atomic = $type->getSingleAtomic();
        if (!$atomic instanceof TKeyedArray || $atomic->fallback_params !== null) {
            return null;
        }

        $keys = [];
        foreach ($atomic->properties as $element) {
            $key = $element->possibly_undefined ? null : self::literalKey($element);
            if ($key === null) {
                return null;
            }

            $keys[] = $key;
        }

        return $keys;
    }

    /**
     * @psalm-pure
     */
    private static function literalKey(Union $type): int|string|null
    {
        if ($type->isSingleIntLiteral()) {
            return $type->getSingleIntLiteral()->value;
        }

        if (!$type->isSingleStringLiteral()) {
            return null;
        }

        $key = $type->getSingleStringLiteral()->value;

        return (string) (int) $key === $key ? (int) $key : $key;
    }

    /**
     * `forget()` unsets a key that `exists()` at the top level and only otherwise splits it on dots to remove a
     * nested element. A dotted key that may not be a present top-level key therefore has an effect the shape
     * does not model.
     *
     * @param list<int|string> $keys
     * @psalm-pure
     */
    private static function hasDottedKeyThatMayWalk(TKeyedArray $shape, array $keys): bool
    {
        foreach ($keys as $key) {
            if (!\is_string($key) || !\str_contains($key, '.')) {
                continue;
            }

            if (!isset($shape->properties[$key]) || $shape->properties[$key]->possibly_undefined) {
                return true;
            }
        }

        return false;
    }

    /**
     * A float or bool key literal (`1.5`, `true`), alone or as an element of a literal key array: PHP casts or
     * rejects it in ways not modelled here.
     *
     * @psalm-pure
     */
    private static function hasFloatOrBoolLiteral(Union $type): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TLiteralFloat || $atomic instanceof TTrue || $atomic instanceof TFalse) {
                return true;
            }

            if ($atomic instanceof TKeyedArray) {
                foreach ($atomic->properties as $element) {
                    if (self::hasFloatOrBoolLiteral($element)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
