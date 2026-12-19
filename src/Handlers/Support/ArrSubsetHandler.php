<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use Illuminate\Support\Arr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use Psalm\Internal\MethodIdentifier;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TBool;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralFloat;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TScalar;
use Psalm\Type\Atomic\TString;
use Psalm\Type\Atomic\TTrue;
use Psalm\Type\Union;

/**
 * Keeps a sealed array SHAPE through `Arr::except()`, `Arr::only()`, `Arr::exceptValues()` and
 * `Arr::onlyValues()`. The generic stubs type these as `array<TKey, TValue>`, which flattens
 * `array{age: int, name: string}` into `array<'age'|'name', int|string>`; this provider answers first for the
 * shape and leaves everything else to the stub (a decline returns null).
 *
 * - `except()` / `only()` with literal keys (one string/int literal, a sealed array of them, or `[]`) remove or
 *   keep exactly those shape keys. An int-like string is the int key PHP stores it as, an absent key is ignored,
 *   and the result stays a list only while the input is one and its keys are still `0..k-1`.
 * - Any other keys, and `exceptValues()` / `onlyValues()`, keep the shape with every key optional, which holds
 *   whichever subset remains.
 *
 * `except()` deletes through `forget()`, which splits a key on dots and removes a NESTED element when the whole
 * key is not a top-level one (and a repeated dotted key walks even when the first occurrence removed the
 * top-level key). The shape cannot say that, so `except()` declines for a literal key containing a dot, and for
 * keys that may contain one (`string`, `mixed`, a template) unless no shape value may hold an array (or an
 * `ArrayAccess` object, which `forget()` also walks). A declined call keeps the stub's generic answer, which
 * also keeps the nested value type (see ArrExceptDotKeyKnownLimitation.phpt). `only()` has no dot notation.
 *
 * Declines: anything but a static call written with the class name (an instance call, `$class::except()`,
 * `self::`/`static::`/`parent::`, a subclass: it may override `forget()`), a method the installed Laravel lacks
 * (`exceptValues()` before 12.46.0 reaches `__callStatic()`), an unpacked argument, an array that is not ONE
 * sealed shape (unsealed, or a union of shapes), and a float or bool key literal.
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

        if (!self::isDirectArrCall($event)) {
            return null;
        }

        $source = $event->getSource();
        if (!$source->getCodebase()->methodExists(new MethodIdentifier(Arr::class, $method), use_method_existence_provider: false)) {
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

        $nodeTypeProvider = $source->getNodeTypeProvider();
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

        $isExcept = $method === 'except';
        $keys = self::literalKeys($keysType);
        if ($keys === null) {
            // `only()` never splits on dots; `except()` may walk into a nested array on a dotted key.
            if ($isExcept && self::mayHoldDottedKey($keysType) && self::mayHoldArray($shape)) {
                return null;
            }

            return self::withEveryKeyOptional($shape);
        }

        if ($isExcept) {
            foreach ($keys as $key) {
                if (\is_string($key) && \str_contains($key, '.')) {
                    return null;
                }
            }

            if ($keys === []) {
                return new Union([$shape]);
            }
        }

        $flipped = \array_flip($keys);
        $properties = $isExcept
            ? \array_diff_key($shape->properties, $flipped)
            : \array_intersect_key($shape->properties, $flipped);

        if ($properties === []) {
            return Type::getEmptyArray();
        }

        return new Union([TKeyedArray::make($properties, is_list: $shape->is_list && self::isListPrefix($properties))]);
    }

    /**
     * Only `Arr::except(...)` written with the class name resolves to Laravel's own `forget()`: an instance, a
     * `$class::` call, `self::`, `static::`, `parent::` and a subclass may all reach an override.
     */
    private static function isDirectArrCall(MethodReturnTypeProviderEvent $event): bool
    {
        $stmt = $event->getStmt();
        if (!$stmt instanceof StaticCall || !$stmt->class instanceof Name) {
            return false;
        }

        if (\in_array($stmt->class->toLowerString(), ['self', 'static', 'parent'], true)) {
            return false;
        }

        $calledClass = $event->getCalledFqClasslikeName();

        return $calledClass === null || \strcasecmp($calledClass, Arr::class) === 0;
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
     * Whether the remaining keys are exactly `0..k-1` in order with the optional ones only trailing, which is
     * what a list shape needs.
     *
     * @param non-empty-array<int|string, Union> $properties
     * @psalm-pure
     */
    private static function isListPrefix(array $properties): bool
    {
        $expected = 0;
        $sawOptional = false;
        foreach ($properties as $key => $type) {
            if ($key !== $expected++) {
                return false;
            }

            if ($type->possibly_undefined) {
                $sawOptional = true;
            } elseif ($sawOptional) {
                return false;
            }
        }

        return true;
    }

    /**
     * The literal keys of a `$keys` argument, in PHP's stored form (`'1'` is the int key `1`), or null when they
     * are not all known: a single string/int literal, `[]`, or a sealed array whose every element is a literal.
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
        if ($atomic instanceof TArray) {
            return $atomic->type_params[1]->isNever() ? [] : null;
        }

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
     * Whether a `$keys` argument may carry a key with a dot, alone or as an element of a keys array. Only an int
     * and a string literal without a dot are known not to; everything else (`string`, `mixed`, a template, a
     * float, ...) may.
     *
     * @psalm-pure
     */
    private static function mayHoldDottedKey(Union $keys): bool
    {
        foreach ($keys->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TKeyedArray) {
                foreach ($atomic->properties as $element) {
                    if (self::mayHoldDottedKey($element)) {
                        return true;
                    }
                }

                if ($atomic->fallback_params !== null && self::mayHoldDottedKey($atomic->fallback_params[1])) {
                    return true;
                }
            } elseif ($atomic instanceof TArray) {
                if (self::mayHoldDottedKey($atomic->type_params[1])) {
                    return true;
                }
            } elseif ($atomic instanceof TLiteralString) {
                if (\str_contains($atomic->value, '.')) {
                    return true;
                }
            } elseif (!$atomic instanceof TInt) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a shape value may be something `forget()` walks into: an array or an `ArrayAccess` object. Only
     * scalars and null are known not to be; `mixed`, a template, `iterable` and any object may.
     *
     * @psalm-pure
     */
    private static function mayHoldArray(TKeyedArray $shape): bool
    {
        foreach ($shape->properties as $value) {
            foreach ($value->getAtomicTypes() as $atomic) {
                if (!self::isScalarOrNull($atomic)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @psalm-pure
     */
    private static function isScalarOrNull(Atomic $atomic): bool
    {
        return $atomic instanceof TInt
            || $atomic instanceof TFloat
            || $atomic instanceof TString
            || $atomic instanceof TBool
            || $atomic instanceof TNull
            || $atomic instanceof TScalar;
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
