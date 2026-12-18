<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Union;

/**
 * Where `Arr::get()` / `Arr::pull()` end up for a literal key on a sealed array shape.
 *
 * {@see self::resolve()} mirrors `Arr::get()`'s actual resolution order: the WHOLE key is checked via
 * `exists()` before any dot-split, then dot segments are walked one at a time
 * (`Illuminate\Support\Arr::get()`).
 *
 * @internal
 *
 * @psalm-immutable
 */
final readonly class ArrKeyLookup
{
    /**
     * @param TKeyedArray $shape the sealed shape the key was looked up in
     * @param string $key the literal key, as written
     * @param ?Union $value the value type with `possibly_undefined` stripped, or null when the key is
     *                      definitely absent (the call then always yields its default)
     * @param bool $maybeAbsent the key may also be absent at runtime, so the default can be returned too
     */
    private function __construct(
        public TKeyedArray $shape,
        public string $key,
        public ?Union $value,
        public bool $maybeAbsent,
    ) {}

    /**
     * The `$array` and `$key` arguments of `get()`/`pull()` (both name them alike), bound by name or position,
     * or null when either is missing or an argument is unpacked: a spread may supply any parameter, `$default`
     * included, so the call's shape is unprovable.
     *
     * `pull()` takes `$array` by reference, so another argument that writes the variable
     * (`Arr::pull($d, 'z', $d = [...])`) runs before Laravel reads it, while Psalm keeps the earlier type on the
     * `$array` node. For `pull()` every other argument must therefore be side-effect free.
     *
     * @param list<Arg> $args
     * @return ?array{Arg, Arg}
     */
    public static function bindArgs(array $args, bool $pull): ?array
    {
        if (ArgUtil::hasUnpack($args)) {
            return null;
        }

        $arrayArg = ArgUtil::boundTo($args, 'array', 0);
        $keyArg = ArgUtil::boundTo($args, 'key', 1);
        if (!$arrayArg instanceof Arg || !$keyArg instanceof Arg) {
            return null;
        }

        if ($pull) {
            foreach ($args as $arg) {
                if ($arg !== $arrayArg && !self::isSideEffectFree($arg->value)) {
                    return null;
                }
            }
        }

        return [$arrayArg, $keyArg];
    }

    /**
     * Whether the call is `parent::get()` / `parent::pull()`. In an `Arr` subclass it resolves to `Arr`'s method,
     * yet the `static::` calls inside (`pull()`'s `get()` and `forget()`) still bind to the subclass. `self::` and
     * `static::` there need no check: the called method id already names the subclass.
     *
     * @psalm-capabilities read-props
     */
    public static function isParentCall(Expr $call): bool
    {
        return $call instanceof StaticCall && $call->class instanceof Name && \strcasecmp($call->class->name, 'parent') === 0;
    }

    /**
     * The lookup of `$keyType` in `$arrayType`, or null when that cannot be told: the array is not a single
     * sealed shape, the key is not a string literal, or the key's landing spot is unprovable.
     *
     * @psalm-pure
     */
    public static function resolve(?Union $arrayType, ?Union $keyType): ?self
    {
        $shape = self::asSealedKeyedArray($arrayType);
        if (!$shape instanceof TKeyedArray || !$keyType instanceof Union || !$keyType->isSingleStringLiteral()) {
            // Also declines a null or int-literal key: neither is a string literal, and
            // `Arr::get(..., null)` returns the whole array, not worth narrowing.
            return null;
        }

        $key = $keyType->getSingleStringLiteral()->value;

        // Arr::get() checks the WHOLE key via exists() BEFORE ever splitting on '.', so a literal key
        // that itself contains a dot must win over the segment walk, but only when it's guaranteed
        // present. If it's merely optional AND contains a dot, Arr::exists() can return false for it at
        // runtime, falling through into the dot-split walk instead of $default; that walk may resolve to
        // a type this shortcut never sees, so decline rather than guess at the union.
        if (\array_key_exists($key, $shape->properties)) {
            $prop = $shape->properties[$key];
            if ($prop->possibly_undefined && \str_contains($key, '.')) {
                return null;
            }

            return new self($shape, $key, $prop->setPossiblyUndefined(false), $prop->possibly_undefined);
        }

        if (!\str_contains($key, '.')) {
            return new self($shape, $key, null, true);
        }

        return self::walkDotPath($shape, $key);
    }

    /**
     * @psalm-assert-if-false !null $this->value
     */
    public function isDefinitelyAbsent(): bool
    {
        return !$this->value instanceof Union;
    }

    /**
     * Only a single-atomic, sealed `TKeyedArray` (no `fallback_params`, which would
     * admit unknown extra keys at runtime) is narrowed. A plain `TArray<K, V>` carries
     * no literal keys, and a multi-atomic union would force flattening shapes that
     * disagree on which keys exist.
     *
     * @psalm-pure
     */
    private static function asSealedKeyedArray(?Union $type): ?TKeyedArray
    {
        if (!$type instanceof Union) {
            return null;
        }

        if (!$type->isSingleAtomic()) {
            // Defensive by design, not merely untested: reachable via a mixed-type union
            // (e.g. array{a: int}|string), where Psalm's combiner leaves the atomics
            // separate. Declines rather than guessing which atomic is the real shape.
            return null;
        }

        $atomic = $type->getSingleAtomic();
        if (!$atomic instanceof TKeyedArray || $atomic->fallback_params !== null) {
            return null;
        }

        return $atomic;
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
     * Walk dot-separated segments the way `Arr::get()` does: descend into each nested
     * shape, landing on "absent" the moment a segment is missing. An intermediate
     * segment that is itself optional (`possibly_undefined`) can be absent at runtime
     * without failing the `array_key_exists()` check the loop performs on the CURRENT
     * level, so its absence surfaces as $default there too: the final value is flagged
     * `maybeAbsent` and the walk keeps going, matching Laravel's foreach exactly.
     *
     * @psalm-pure
     */
    private static function walkDotPath(TKeyedArray $shape, string $key): ?self
    {
        $current = $shape;
        $sawOptionalSegment = false;
        $segments = \explode('.', $key);
        $lastIndex = \count($segments) - 1;

        foreach ($segments as $i => $segment) {
            if (!\array_key_exists($segment, $current->properties)) {
                return new self($shape, $key, null, true);
            }

            $propType = $current->properties[$segment];
            if ($propType->possibly_undefined) {
                $sawOptionalSegment = true;
            }

            if ($i === $lastIndex) {
                return new self($shape, $key, $propType->setPossiblyUndefined(false), $sawOptionalSegment);
            }

            $next = self::asSealedKeyedArray($propType);
            if (!$next instanceof TKeyedArray) {
                // Not a further-describable shape (plain TArray, unsealed, union, or a
                // scalar) but segments remain — can't prove whether the remaining path
                // exists at runtime.
                return null;
            }

            $current = $next;
        }

        // Unreachable: the loop always returns on its last iteration.
        return null;
    }
}
