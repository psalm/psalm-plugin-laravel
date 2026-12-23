<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\UnionType;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Type\Comparator\TypeComparisonResult;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
use Psalm\Internal\TypeVisitor\TypeVariableResolver;
use Psalm\LaravelPlugin\Internal\GenericReceiver;
use Psalm\LaravelPlugin\Internal\LateStatic;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TBool;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TIterable;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TMixed;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNonEmptyArray;
use Psalm\Type\Atomic\TNonEmptyString;
use Psalm\Type\Atomic\TNonFalsyString;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TObject;
use Psalm\Type\Atomic\TResource;
use Psalm\Type\Atomic\TScalar;
use Psalm\Type\Atomic\TString;
use Psalm\Type\Union;

/**
 * Narrows Collection::filter(), Collection::where(), Collection::reject() and Collection::whereNotNull() return types.
 *
 * filter() without a callback (or with an explicit null):
 *   Calls array_filter(), removing all falsy values. Removes `null` and `false` from
 *   TValue and narrows `string` → `non-falsy-string`, `array` → `non-empty-array`.
 *
 * filter(callable) and where(callable) with a recognized predicate body:
 *   Laravel forwards a callable where() to filter() at runtime, so both share one
 *   matcher. It needs a single-param (non-variadic, non-by-ref) closure or arrow fn whose
 *   native param type (if any) accepts every TValue atomic without coercion, and whose
 *   body is one expression of these AST shapes (function calls must resolve to the
 *   global builtin, not a namespaced or imported function):
 *
 *   - Identity: `fn ($x) => $x` / `function ($x) { return $x; }` → removeFalsy (drops
 *     null/false, narrows string→non-falsy-string, array→non-empty-array).
 *   - Null check: `!is_null($x)`, `$x !== null`, `null !== $x` → remove `null`.
 *   - Instanceof: `fn ($x) => $x instanceof Foo` → intersect TValue with `Foo` (keeps
 *     Foo and its subclasses; `mixed` collapses to `Foo`).
 *   - Type-check function with one argument: `is_string($x)` and friends (is_int,
 *     is_array, is_object, is_bool, is_float, is_null, is_callable, is_scalar,
 *     is_iterable, is_resource) → intersect TValue with the primitive type.
 *   - Class check: `is_subclass_of($x, Foo::class)` / `is_a($x, Foo::class[, true|false])`
 *     → objects intersect with Foo; strings become `class-string<…&Foo>` only when
 *     strings are allowed (default true for is_subclass_of, false for is_a). Any
 *     template or other unsupported atomic in TValue declines narrowing.
 *
 *   Anything else (key-dependent 2-param callbacks, property access, complex
 *   comparisons, other negations, multi-statement bodies) is opaque to this AST matcher
 *   and Psalm uses its default static return. Larastan does scope-based predicate
 *   evaluation via PHPStan's filterByTruthyValue, which Psalm has no public equivalent
 *   for. See issue #1018.
 *
 *   filter() declares `(callable(TValue, TKey): bool)|null`, so identity closures that
 *   return the value (not bool) are rejected upstream there; where() declares
 *   `callable|string $key` loosely and accepts every shape.
 *
 * whereNotNull() without a key argument:
 *   Removes only `null` from TValue (does not narrow other falsy types).
 *
 * filter(Closure), where(Closure) and reject(Closure) with a class-typed first parameter:
 *   Laravel calls the callback for every element and keeps the original item; PHP never
 *   coerces an object into a class type, so any non-instance throws TypeError. TValue is
 *   therefore narrowed to the parameter's class (`fn (Dog $d)` on `Collection<int, Animal>`
 *   returns `Collection<int, Dog>`), also from `mixed`. Only class/interface/enum names and
 *   null (`?Dog`) qualify; scalar params decline (Laravel runs callbacks in coercive mode, whatever
 *   `strict_types` the user's file declares: the calling file decides, so "5" passes `int` and
 *   stays a string), and so does a param unrelated to TValue (Psalm's
 *   InvalidArgument stays). For filter/where the predicate matcher above then runs on the
 *   narrowed TValue; reject() gets only the param narrowing. Closure and arrow-fn literals
 *   only. Return type only: ArgumentTypeCoercion is still reported. Param narrowing also needs
 *   an exact-base receiver (Collection, LazyCollection or Eloquent\Collection, no intersection
 *   or template) and declines `self`/`static`/`parent` param types (closures can be rebound).
 *   reject()/where() on an Eloquent\Collection receiver never reach this handler.
 *
 * Not covered (intentionally, 80/20):
 * - Numeric falsy types (0, 0.0) are not narrowed — Psalm has no `non-zero-int` atomic
 *   type, so the complexity of constructing `int<min, -1>|int<1, max>` isn't worth it.
 * - `Enumerable` type-hints — the handler only fires for Collection and LazyCollection
 *   concrete types, not the Enumerable interface.
 * - whereNotNull($key) with a string key — we don't narrow TValue when filtering by a
 *   nested field key, since the item type itself is unchanged.
 * - reject() predicate-body inversion (`reject(fn ($x) => $x === null)`).
 * - where(column, operator, value) — column/operator/value form leaves TValue unchanged.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/441
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/706
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1018
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1648
 */
final class CollectionFilterHandler implements MethodReturnTypeProviderInterface
{
    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [Collection::class, LazyCollection::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();

        if ($method === 'filter') {
            return self::handleFilter($event);
        }

        if ($method === 'where') {
            return self::narrowByCallback($event);
        }

        if ($method === 'reject') {
            return self::narrowByCallback($event, matchPredicate: false);
        }

        if ($method === 'wherenotnull') {
            return self::handleWhereNotNull($event);
        }

        return null;
    }

    private static function handleFilter(MethodReturnTypeProviderEvent $event): ?Union
    {
        if (!self::isCalledWithoutArgOrNull($event)) {
            return self::narrowByCallback($event);
        }

        $templateTypeParameters = $event->getTemplateTypeParameters();
        if ($templateTypeParameters === null || \count($templateTypeParameters) < 2) {
            return null;
        }

        $narrowed = self::removeFalsyTypes(self::resolveValueType($templateTypeParameters[1], $event));
        if (!$narrowed instanceof Union) {
            return null; // nothing to narrow, or would become empty
        }

        return self::buildNarrowedReturn($event, $templateTypeParameters[0], $narrowed);
    }

    /**
     * Narrow filter(callable) / where(callable) / reject(callable) when the sole argument is a
     * closure literal: first from a class-typed first parameter, then (filter/where only) from
     * a recognized predicate body run on the param-narrowed TValue. Returns null for anything
     * else so Psalm's default static return stands.
     *
     * Not annotated `@psalm-mutation-free` because the type-check branches reach into
     * Psalm's codebase (`getCodebase()`, `Type::intersectUnionTypes`) and PhpParser
     * attributes (`Name::getAttribute`), which Psalm treats as impure.
     */
    private static function narrowByCallback(MethodReturnTypeProviderEvent $event, bool $matchPredicate = true): ?Union
    {
        $args = $event->getCallArgs();
        if (\count($args) !== 1) {
            return null;
        }

        $closure = $args[0]->value;
        if (!$closure instanceof Closure && !$closure instanceof ArrowFunction) {
            return null;
        }

        $templateTypeParameters = $event->getTemplateTypeParameters();
        if ($templateTypeParameters === null || \count($templateTypeParameters) < 2) {
            return null;
        }

        $source = $event->getSource();
        $tValue = self::resolveValueType($templateTypeParameters[1], $event);
        $paramNarrowed = self::isExactBaseReceiver($event, $source)
            ? self::narrowByParamType($closure, $tValue, $source)
            : null;
        $narrowed = $matchPredicate
            ? self::narrowByPredicate($closure, $paramNarrowed ?? $tValue, $source)
            : null;
        $narrowed ??= $paramNarrowed;

        if (!$narrowed instanceof Union) {
            return null;
        }

        return self::buildNarrowedReturn($event, $templateTypeParameters[0], $narrowed);
    }

    /**
     * Param narrowing rewrites TValue positionally, which is only right for the three classes
     * whose `(TKey, TValue)` templates map one-to-one. A subclass with a different template
     * layout (`Bag<V, M> extends Collection<int, V>`), a template-bounded receiver
     * (`C of Collection`) or an intersection would receive a type it does not declare.
     */
    private static function isExactBaseReceiver(MethodReturnTypeProviderEvent $event, StatementsSource $source): bool
    {
        $stmt = $event->getStmt();
        $exact = [\strtolower(Collection::class), \strtolower(LazyCollection::class), \strtolower(EloquentCollection::class)];
        if (!$stmt instanceof MethodCall
            || !\in_array(\strtolower($event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName()), $exact, true)
        ) {
            return false;
        }

        $receiver = $source->getNodeTypeProvider()->getType($stmt->var);
        if (!$receiver instanceof Union) {
            return false;
        }

        foreach ($receiver->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject
                || $atomic->extra_types !== []
                || !\in_array(\strtolower($atomic->value), $exact, true)
            ) {
                return false;
            }
        }

        return true;
    }

    private static function narrowByPredicate(Closure|ArrowFunction $closure, Union $tValue, StatementsSource $source): ?Union
    {
        $body = self::extractSingleParamClosureBody($closure);
        if ($body === null) {
            return null;
        }

        [$paramName, $bodyExpr] = $body;
        $codebase = $source->getCodebase();

        $call = $bodyExpr instanceof BooleanNot ? $bodyExpr->expr : $bodyExpr;
        if ($call instanceof FuncCall && !self::callsGlobalFunction($call, $source)) {
            return null;
        }

        if (!self::paramReceivesItemUnchanged($closure, $tValue, $source)) {
            return null;
        }

        $classCheck = self::classCheckTarget($bodyExpr, $paramName);

        if (self::isVarRef($bodyExpr, $paramName)) {
            // Identity closure body — same value passes the predicate iff truthy.
            return self::removeFalsyTypes($tValue);
        }

        if (self::isNotNullCheck($bodyExpr, $paramName)) {
            return self::removeNullType($tValue);
        }

        if ($classCheck !== null) {
            return self::narrowByClassCheck($tValue, $classCheck[0], $classCheck[1], $codebase);
        }

        return self::narrowByTypeCheck($bodyExpr, $paramName, $tValue, $codebase);
    }

    /**
     * Laravel calls the callback for every element, and PHP never coerces an object into a class
     * type: a non-instance (or null for a non-nullable param) throws TypeError. So every element
     * of the result is an instance of the first parameter's native class type.
     *
     * Declines unless every param atomic is a plain class/interface/enum name or null (scalars
     * are coerced in Laravel's non-strict mode: "5" passes `int` and stays a string in the
     * result), and unless TValue is mixed or already accepts the param's classes, so an unrelated
     * param keeps Psalm's InvalidArgument and today's result. Each TValue atomic is intersected
     * with the param: kept when the param accepts it, replaced by the param's subclasses of it
     * otherwise.
     */
    private static function narrowByParamType(Closure|ArrowFunction $closure, Union $tValue, StatementsSource $source): ?Union
    {
        $param = $closure->params[0] ?? null;
        $signature = self::closureType($closure, $source)->params[0]->signature_type ?? null;
        if ($param === null || $param->variadic || $param->byRef || !$signature instanceof Union) {
            return null;
        }

        // Closures can be rebound, and Psalm resolves `self` to the lexical class (`parent` stays
        // unexpanded), so the declared signature does not tell what the callback receives.
        $nativeTypes = $param->type instanceof UnionType ? $param->type->types : [$param->type instanceof NullableType ? $param->type->type : $param->type];
        foreach ($nativeTypes as $native) {
            if ($native instanceof Name && $native->isSpecialClassName()) {
                return null;
            }
        }

        $classes = [];
        foreach ($signature->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if ($atomic::class !== TNamedObject::class || $atomic->extra_types !== []) {
                return null;
            }

            $classes[] = $atomic;
        }

        if ($classes === [] || $tValue->getTemplateTypes() !== []) {
            return null;
        }

        $codebase = $source->getCodebase();
        if (!$tValue->isMixed() && !self::isContained($codebase, new Union($classes), $tValue)) {
            return null;
        }

        $narrowed = [];
        foreach ($tValue->getAtomicTypes() as $atomic) {
            if (self::isContained($codebase, new Union([$atomic]), $signature)) {
                $narrowed[] = $atomic;
                continue;
            }

            foreach ($signature->getAtomicTypes() as $paramAtomic) {
                if (self::isContained($codebase, new Union([$paramAtomic]), new Union([$atomic]))) {
                    $narrowed[] = $paramAtomic;
                }
            }
        }

        $result = $narrowed === [] ? null : new Union($narrowed);

        return $result?->getId() === $tValue->getId() ? null : $result;
    }

    /** Containment without coercion: a supertype-to-subtype coercion counts as NOT contained. */
    private static function isContained(Codebase $codebase, Union $input, Union $container): bool
    {
        $comparison = new TypeComparisonResult();

        return UnionTypeComparator::isContainedBy($codebase, $input, $container, union_comparison_result: $comparison)
            && $comparison->type_coerced !== true
            && $comparison->type_coerced_from_mixed !== true;
    }

    /**
     * Whether the call resolves to a global function the way PHP does: a same-named function
     * in the current namespace or a `use function` import wins over the builtin.
     */
    private static function callsGlobalFunction(FuncCall $call, StatementsSource $source): bool
    {
        if (!$call->name instanceof Name || !$source instanceof StatementsAnalyzer) {
            return false;
        }

        $name = $call->name->toString();
        if ($call->name instanceof FullyQualified) {
            return !\str_contains($name, '\\');
        }

        $functions = $source->getCodebase()->functions;
        $resolved = $functions->getFullyQualifiedFunctionNameFromString($name, $source);

        return $resolved === $name || !$functions->functionExists($source, \strtolower($resolved));
    }

    /** The closure literal's inferred type, which carries the native param signatures. */
    private static function closureType(Expr $closure, StatementsSource $source): ?TClosure
    {
        foreach ($source->getNodeTypeProvider()->getType($closure)?->getAtomicTypes() ?? [] as $atomic) {
            if ($atomic instanceof TClosure) {
                return $atomic;
            }
        }

        return null;
    }

    /**
     * Laravel invokes the callback in coercive typing mode, so a scalar-typed param may receive
     * a converted item (`Stringable` → string, int → string). Narrowing is only sound when every
     * TValue atomic already fits the param's native type without a cast.
     */
    private static function paramReceivesItemUnchanged(Expr $closure, Union $tValue, StatementsSource $source): bool
    {
        $atomic = self::closureType($closure, $source);
        if (!$atomic instanceof TClosure) {
            return false;
        }

        $signature = $atomic->params[0]->signature_type ?? null;
        if (!$signature instanceof Union) {
            return true;
        }

        $comparison = new TypeComparisonResult();

        return UnionTypeComparator::isContainedBy(
            $source->getCodebase(),
            $tValue,
            $signature,
            union_comparison_result: $comparison,
            allow_float_int_equality: false,
        ) && $comparison->to_string_cast !== true;
    }

    private static function handleWhereNotNull(MethodReturnTypeProviderEvent $event): ?Union
    {
        // Only narrow when called with no key (or explicit null key).
        // With a string key, whereNotNull filters by a nested field — TValue type is unchanged.
        if (!self::isCalledWithoutArgOrNull($event)) {
            return null;
        }

        $templateTypeParameters = $event->getTemplateTypeParameters();
        if ($templateTypeParameters === null || \count($templateTypeParameters) < 2) {
            return null;
        }

        $narrowed = self::removeNullType(self::resolveValueType($templateTypeParameters[1], $event));
        if (!$narrowed instanceof Union) {
            return null; // nothing to narrow, or would become empty
        }

        return self::buildNarrowedReturn($event, $templateTypeParameters[0], $narrowed);
    }

    /**
     * TValue as the types that reached it: collect() and `new Collection()` leave it open as a Psalm type
     * variable (`` `_0 ``), whose atomics none of the narrowing rules match. Only the inspected value is
     * resolved; TKey is forwarded as is (see buildNarrowedReturn()).
     */
    private static function resolveValueType(Union $tValue, MethodReturnTypeProviderEvent $event): Union
    {
        return TypeVariableResolver::resolveTopLevel($tValue, $event->getSource()->getCodebase());
    }

    /**
     * Build the narrowed return type with the same Collection subclass, plain only for a receiver proven plain.
     * $tKey must stay the event's own Union: {@see GenericReceiver::rebuild()} keeps a `*` only by identity.
     */
    private static function buildNarrowedReturn(
        MethodReturnTypeProviderEvent $event,
        Union $tKey,
        Union $narrowedValue,
    ): Union {
        $className = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $isStatic = !LateStatic::isPlainReceiver($event, $className);

        // `&static` already bound to the receiver, matching `return static`; unbound, it binds again on later calls.
        return new Union([
            GenericReceiver::rebuild(GenericReceiver::of($event, $className), $className, [$tKey, $narrowedValue])
                ->setIsStatic($isStatic, $isStatic),
        ]);
    }

    /**
     * Check if the method was called with no arguments or with an explicit null literal.
     *
     * Both filter(null) and whereNotNull(null) treat an explicit null argument as
     * equivalent to no argument — it means "no callback" and "filter by value itself",
     * respectively.
     *
     * @psalm-mutation-free
     */
    private static function isCalledWithoutArgOrNull(MethodReturnTypeProviderEvent $event): bool
    {
        $args = $event->getCallArgs();

        if ($args === []) {
            return true;
        }

        return \count($args) === 1 && self::isNullConst($args[0]->value);
    }

    /** @psalm-mutation-free */
    private static function isNullConst(Expr $expr): bool
    {
        return $expr instanceof ConstFetch && \strtolower((string) $expr->name) === 'null';
    }

    /**
     * For a single-param Closure or ArrowFunction, return [$paramName, $bodyExpr].
     * Returns null for unrecognized shapes (variadic, by-ref, multi-param, multi-statement
     * Closure bodies, variable-variable param names).
     *
     * @return array{string, Expr}|null
     * @psalm-mutation-free
     */
    private static function extractSingleParamClosureBody(Expr $expr): ?array
    {
        if (!$expr instanceof Closure && !$expr instanceof ArrowFunction) {
            return null;
        }

        if (\count($expr->params) !== 1) {
            return null;
        }

        $param = $expr->params[0];
        // Variadic captures all callback args as an array — `fn (...$xs) => $xs` returns
        // [$value, $key] at runtime (always truthy when non-empty), breaking the narrowing
        // semantics for every supported predicate shape. By-ref params are opaque for the
        // same reason: the callback no longer receives the item as a plain value.
        if ($param->variadic || $param->byRef) {
            return null;
        }

        if (!$param->var instanceof Variable || !\is_string($param->var->name)) {
            return null;
        }

        $paramName = $param->var->name;

        if ($expr instanceof ArrowFunction) {
            return [$paramName, $expr->expr];
        }

        // Closure body must be exactly `return $expr;` (single statement, non-empty return).
        if (\count($expr->stmts) !== 1) {
            return null;
        }

        $stmt = $expr->stmts[0];
        if (!$stmt instanceof Return_ || !$stmt->expr instanceof \PhpParser\Node\Expr) {
            return null;
        }

        return [$paramName, $stmt->expr];
    }

    /** @psalm-mutation-free */
    private static function isVarRef(Expr $expr, string $name): bool
    {
        return $expr instanceof Variable && $expr->name === $name;
    }

    /**
     * Match instanceof and is_* type-check predicates whose argument is the closure
     * param. Returns the intersected TValue, or null if the predicate shape isn't
     * recognized or the intersection is empty.
     */
    private static function narrowByTypeCheck(Expr $body, string $paramName, Union $tValue, Codebase $codebase): ?Union
    {
        $target = self::predicateTargetType($body, $paramName);
        if (!$target instanceof \Psalm\Type\Union) {
            return null;
        }

        $intersected = Type::intersectUnionTypes($tValue, $target, $codebase);
        if (!$intersected instanceof \Psalm\Type\Union || $intersected->getAtomicTypes() === []) {
            return null;
        }

        return $intersected;
    }

    /**
     * Map a recognized type-check predicate body to the Union it narrows TValue toward.
     *
     * Supported shapes:
     *   - `$x instanceof Foo` → `Foo`
     *   - `is_string($x)` / `is_int($x)` / `is_array($x)` / `is_object($x)` / `is_bool($x)` /
     *     `is_float($x)` / `is_null($x)` / `is_callable($x)` / `is_scalar($x)` /
     *     `is_iterable($x)` / `is_resource($x)`, with exactly one argument
     */
    private static function predicateTargetType(Expr $body, string $paramName): ?Union
    {
        if ($body instanceof Instanceof_
            && self::isVarRef($body->expr, $paramName)
            && $body->class instanceof Name
        ) {
            $fqcn = self::resolveClassName($body->class);
            if ($fqcn === '') {
                return null;
            }

            return new Union([new TNamedObject($fqcn)]);
        }

        // An extra argument changes semantics (`is_callable($x, true)` only checks syntax).
        return match (self::singleArgFunctionName($body, $paramName)) {
            'is_string' => new Union([new TString()]),
            'is_int', 'is_integer', 'is_long' => new Union([new TInt()]),
            'is_array' => new Union([new TArray([Type::getArrayKey(), Type::getMixed()])]),
            'is_object' => new Union([new TObject()]),
            'is_bool' => new Union([new TBool()]),
            // No is_real: removed in PHP 8, so a userland global function may own the name.
            'is_float', 'is_double' => new Union([new TFloat()]),
            'is_null' => new Union([new TNull()]),
            'is_callable' => new Union([new TCallable()]),
            'is_scalar' => new Union([new TScalar()]),
            // Objects pass is_iterable() only as Traversable; plain TIterable would drop them.
            'is_iterable' => new Union([new TIterable(), new TNamedObject(\Traversable::class)]),
            'is_resource' => new Union([new TResource()]),
            default => null,
        };
    }

    /** `!is_null($x)`, `$x !== null`, or `null !== $x`. */
    private static function isNotNullCheck(Expr $body, string $paramName): bool
    {
        if ($body instanceof BooleanNot) {
            return self::singleArgFunctionName($body->expr, $paramName) === 'is_null';
        }

        return $body instanceof NotIdentical
            && ((self::isVarRef($body->left, $paramName) && self::isNullConst($body->right))
                || (self::isNullConst($body->left) && self::isVarRef($body->right, $paramName)));
    }

    /** Lowercased name of a `func($x)` call whose only argument is the closure param. */
    private static function singleArgFunctionName(Expr $expr, string $paramName): ?string
    {
        $call = self::functionCall($expr);
        if ($call === null || \count($call[1]) !== 1 || !self::isVarRef($call[1][0], $paramName)) {
            return null;
        }

        return $call[0];
    }

    /**
     * Lowercased function name and positional argument values of a static-name call.
     * Null for dynamic names, unpacked or named args, and first-class callable syntax.
     *
     * @return array{string, list<Expr>}|null
     */
    private static function functionCall(Expr $expr): ?array
    {
        if (!$expr instanceof FuncCall || !$expr->name instanceof Name) {
            return null;
        }

        $values = [];
        foreach ($expr->args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }

            $values[] = $arg->value;
        }

        return [$expr->name->toLowerString(), $values];
    }

    /**
     * Match `is_a($x, Foo::class[, true|false])` / `is_subclass_of($x, Foo::class[, true|false])`.
     *
     * @return array{string, bool}|null [FQCN, allow_string]
     */
    private static function classCheckTarget(Expr $body, string $paramName): ?array
    {
        $call = self::functionCall($body);
        if ($call === null || ($call[0] !== 'is_a' && $call[0] !== 'is_subclass_of')) {
            return null;
        }

        [$name, $args] = $call;
        $count = \count($args);
        if ($count < 2 || $count > 3 || !self::isVarRef($args[0], $paramName)) {
            return null;
        }

        $class = $args[1];
        if (!$class instanceof ClassConstFetch
            || !$class->class instanceof Name
            || $class->class->isSpecialClassName()
            || !$class->name instanceof Identifier
            || $class->name->toLowerString() !== 'class'
        ) {
            return null;
        }

        // PHP defaults: is_subclass_of() accepts class strings, is_a() does not.
        $allowString = $name === 'is_subclass_of';
        if ($count === 3) {
            $flag = $args[2];
            if (!$flag instanceof ConstFetch || !\in_array($flag->name->toLowerString(), ['true', 'false'], true)) {
                return null;
            }

            $allowString = $flag->name->toLowerString() === 'true';
        }

        $fqcn = self::resolveClassName($class->class);

        return $fqcn === '' ? null : [$fqcn, $allowString];
    }

    /**
     * Narrow TValue for an is_a() / is_subclass_of() predicate. Returns null when any atomic
     * is unsupported or nothing survives.
     */
    private static function narrowByClassCheck(Union $tValue, string $fqcn, bool $allowString, Codebase $codebase): ?Union
    {
        $narrowed = [];
        foreach ($tValue->getAtomicTypes() as $atomic) {
            $kept = self::classCheckAtomic($atomic, $fqcn, $allowString, $codebase);
            if ($kept === null) {
                return null;
            }

            \array_push($narrowed, ...$kept);
        }

        return $narrowed === [] ? null : new Union($narrowed);
    }

    /**
     * Objects intersect with Foo; strings become `class-string<…&Foo>` when allowed; other
     * scalars, null, and arrays drop out ([]). Null for atomics these rules don't cover
     * (templates, mixed variants, refined strings, callable, ...).
     *
     * @return list<Atomic>|null
     */
    private static function classCheckAtomic(Atomic $atomic, string $fqcn, bool $allowString, Codebase $codebase): ?array
    {
        $target = new Union([new TNamedObject($fqcn)]);

        if ($atomic::class === TMixed::class) {
            return $allowString
                ? [new TNamedObject($fqcn), new TClassString($fqcn, new TNamedObject($fqcn))]
                : [new TNamedObject($fqcn)];
        }

        if ($atomic instanceof TObject || $atomic instanceof TNamedObject) {
            return \array_values(Type::intersectUnionTypes(new Union([$atomic]), $target, $codebase)?->getAtomicTypes() ?? []);
        }

        if ($atomic instanceof TString && $allowString) {
            // class-string<Foo> is a subtype only of these; other refinements (literal, lowercase,
            // numeric, template/dependent class strings) would be lost or widened.
            $mappable = [TString::class, TNonEmptyString::class, TNonFalsyString::class, TClassString::class];
            if (!\in_array($atomic::class, $mappable, true)) {
                return null;
            }

            $asType = $atomic instanceof TClassString ? $atomic->as_type : null;
            $classes = $asType instanceof TNamedObject
                ? Type::intersectUnionTypes(new Union([$asType]), $target, $codebase)
                : $target;

            $classStrings = [];
            foreach ($classes?->getAtomicTypes() ?? [] as $class) {
                if (!$class instanceof TNamedObject) {
                    return null;
                }

                $classStrings[] = new TClassString($class->value, $class);
            }

            return $classStrings;
        }

        $dropped = $atomic instanceof TString || $atomic instanceof TInt || $atomic instanceof TFloat
            || $atomic instanceof TBool || $atomic instanceof TNull
            || $atomic instanceof TArray || $atomic instanceof TKeyedArray;

        return $dropped ? [] : null;
    }

    /**
     * Resolve a class name node to its FQCN. Prefers Psalm's `resolvedName` attribute
     * (Psalm's SimpleNameResolver stores it as a string via `.toString()`) and falls
     * back to the source spelling.
     *
     * `@psalm-var` (not `@var`) so Rector preserves it (Rector ignores `@psalm-` prefixed annotations).
     * Declaring the local as `string|null` rather than letting it default to mixed avoids the coverage hit
     * that a bare `mixed` assignment would cause.
     */
    private static function resolveClassName(Name $name): string
    {
        /** @psalm-var string|null $resolved */
        $resolved = $name->getAttribute('resolvedName');

        return $resolved ?? $name->toString();
    }

    /**
     * Remove only `null` from the union type. Used for whereNotNull() narrowing.
     *
     * Unlike removeFalsyTypes(), this does not remove `false` or narrow strings/arrays,
     * since whereNotNull() only guarantees items are !== null.
     *
     * Returns null if nothing changed or narrowing would leave the union empty.
     *
     * @psalm-pure
     */
    private static function removeNullType(Union $type): ?Union
    {
        $atomics = $type->getAtomicTypes();
        $filtered = [];
        $changed = false;

        foreach ($atomics as $atomic) {
            if ($atomic instanceof TNull) {
                $changed = true;
                continue;
            }

            $filtered[] = $atomic;
        }

        if (!$changed || $filtered === []) {
            return null;
        }

        return new Union($filtered);
    }

    /**
     * Remove falsy types and narrow remaining types to their non-empty variants.
     *
     * - Removes `null` and `false` entirely
     * - Narrows `string` and `non-empty-string` → `non-falsy-string`, `array` → `non-empty-array`
     *
     * Returns null if nothing changed or narrowing would leave the union empty.
     *
     * @psalm-pure
     */
    private static function removeFalsyTypes(Union $type): ?Union
    {
        $atomics = $type->getAtomicTypes();
        $filtered = [];
        $changed = false;

        foreach ($atomics as $atomic) {
            if ($atomic instanceof TNull || $atomic instanceof TFalse) {
                $changed = true;
                continue;
            }

            $narrowed = self::narrowAtomic($atomic);
            if ($narrowed !== $atomic) {
                $changed = true;
            }

            $filtered[] = $narrowed;
        }

        if (!$changed || $filtered === []) {
            return null;
        }

        return new Union($filtered);
    }

    /**
     * Narrow an atomic type to its non-empty variant where possible.
     *
     * array_filter() removes "", "0", and [] — so `string` and `non-empty-string` (which still admits "0")
     * become `non-falsy-string`, and `array` becomes `non-empty-array`. Other subtypes are left as-is.
     *
     * Not narrowed: int/float — Psalm has no `non-zero-int` atomic type, and constructing
     * `int<min, -1>|int<1, max>` adds complexity for a rare use case.
     *
     * @psalm-pure
     */
    private static function narrowAtomic(Atomic $atomic): Atomic
    {
        // Exact-class checks: TNonFalsyString extends TNonEmptyString, and literal/lowercase/class-string
        // subtypes would lose information if replaced.
        if ($atomic::class === TString::class || $atomic::class === TNonEmptyString::class) {
            return new TNonFalsyString();
        }

        // Narrow TArray but not TNonEmptyArray or other subclasses
        if ($atomic::class === TArray::class) {
            return new TNonEmptyArray($atomic->type_params);
        }

        return $atomic;
    }
}
