<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser;
use Psalm\Codebase;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
use Psalm\Internal\Type\TypeExpander;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\PivotColumnResolver;
use Psalm\LaravelPlugin\Handlers\Magic\ReturnTypeResolver;
use Psalm\LaravelPlugin\Internal\Ast\BodyReturnCollectorVisitor;
use Psalm\LaravelPlugin\Internal\Ast\CachedClosureTypeFactory;
use Psalm\LaravelPlugin\Internal\Ast\ClassMethodResolver;
use Psalm\LaravelPlugin\Internal\Ast\ClosureTypeFactory;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\PropertyHookStorage;
use Psalm\Storage\PropertyStorage;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TMixed;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * Extracts relationship metadata from a model method's AST body and declared return types,
 * without invoking the method.
 *
 * This enables property type resolution for relationship accessors even when the
 * return type lacks generic annotations. For example, given:
 *
 *   public function vault(): BelongsTo { return $this->belongsTo(Vault::class); }
 *
 * This parser extracts both "belongsTo" (factory method) and "App\Models\Vault" (related model).
 *
 * Handles:
 * - Direct returns: return $this->belongsTo(Vault::class)
 * - Chained methods: return $this->belongsTo(Vault::class)->withDefault()
 * - No declared return type: public function image() { return $this->morphOne(Image::class, 'imageable'); }
 * - Trait-hosted methods: the body is read from the trait, `self::class` / `static::class` bind to
 *   the composing class; a trait picked with `insteadof`, at any nesting depth, supplies the body (Psalm's
 *   declaring-method map follows the pick) (#1613)
 * - Several returns (early returns in `if` / loops): only when every one resolves to the same relation;
 *   null exits (`return;` / `return null;`) are skipped and mark the result `nullable`
 * - Delegation to another relation method, dispatched as PHP does (receiver override; private
 *   methods bind to the calling scope):
 *   public function openPosts(): HasMany { return $this->posts()->where('open', true); }
 *   Only under the conditions of {@see parseDelegation()} (#1613)
 * - Delegation through a typed model property retains the target relation's owner (#2532).
 *
 * @psalm-type ParsedRelation = array{relationClass: class-string<Relation>, relatedModel: ?string, intermediateModel: ?string, pivotModel: ?string, accessor: ?string, pivotColumns: list<string>, pivotTable: string|false|null, pivotVisible: bool, proof: array{receiver: bool, pivot: ?bool, accessor: bool, propertyTargets?: array<class-string<Model>, true>}, nullable: bool, bindingClass?: string}
 * @psalm-type LocatedRelationMethod = array{declaring: MethodIdentifier, appearingClass: string, isTrait: bool, private: bool, publicInstance: bool, relationTyped: bool}
 * @internal
 */
final class RelationMethodParser
{
    /**
     * Parsed result: the relationship factory method, related model FQCN, and (for "through"
     * relations only) the intermediate model FQCN. For BelongsToMany / MorphToMany only,
     * the chain is also scanned for `->using(Pivot::class)` and `->as('accessor')` mutations
     * which rebind TPivotModel / TAccessor on the relation.
     *
     * relatedModel is null when:
     * - The relation is polymorphic (morphTo) — the related type is not statically determinable
     * - The first argument could not be statically resolved (e.g. a variable or method call)
     *
     * intermediateModel is non-null only for hasOneThrough / hasManyThrough — for every other
     * relation factory it stays null. Resolves the same way as relatedModel: missing or non-
     * literal class-string arguments produce null.
     *
     * pivotModel / accessor are non-null only when an explicit `->using(...)` / `->as(...)` was
     * detected on a BelongsToMany or MorphToMany chain with a statically resolvable argument.
     * Other relations leave them null. pivotColumns lists the literal `->withPivot(...)` columns of
     * such a chain and pivotTable the table they live in ({@see PivotColumnResolver::table()}; false:
     * no refinement is safe). pivotVisible is true when every link of the chain is known to keep the relation
     * and its pivot class ({@see PivotColumnResolver::keepsPivot()}).
     * Diagnostic proof tracks whether the factory is on `$this` through a known chain, and whether
     * each pivot template is proven independently of the defaults used by inference.
     *
     * @var array<string, ?ParsedRelation>
     */
    private static array $cache = [];

    /**
     * parse() keys on the current delegation path. Revisiting one means the bodies delegate in a
     * cycle (`a()` returns `$this->b()`, `b()` returns `$this->a()`), which never builds a relation.
     *
     * @var array<string, true>
     */
    private static array $resolving = [];

    /**
     * Eloquent\Builder methods declared `static` / `$this` that return a different instance.
     */
    private const NEW_INSTANCE_METHODS = ['clone', 'applyscopes'];

    /** @var ?list<mixed> Eloquent\Builder::$passthru of the running Laravel; null until first read */
    private static ?array $passthru = null;

    public static function reset(): void
    {
        self::$cache = [];
        self::$resolving = [];
        self::$passthru = null;
    }

    /**
     * Maps HasRelationships factory method names to their corresponding Relation class FQCNs.
     *
     * @var array<string, class-string<Relation>>
     */
    private const FACTORY_TO_RELATION = [
        'hasone' => HasOne::class,
        'hasmany' => HasMany::class,
        'hasonethrough' => HasOneThrough::class,
        'hasmanythrough' => HasManyThrough::class,
        'belongsto' => BelongsTo::class,
        'belongstomany' => BelongsToMany::class,
        'morphone' => MorphOne::class,
        'morphmany' => MorphMany::class,
        'morphto' => MorphTo::class,
        'morphtomany' => MorphToMany::class,
        'morphedbymany' => MorphToMany::class,
    ];

    /**
     * Parse a relationship method body and extract the relation class, related model, (for
     * through relations only) the intermediate model, and (for BelongsToMany / MorphToMany
     * only) any `->using()` / `->as()` mutations detected on the chain.
     *
     * @return ?ParsedRelation
     *         null if the method cannot be parsed as a relationship method.
     *         relatedModel is null when polymorphic (morphTo) or when the first argument
     *         could not be statically resolved. intermediateModel is non-null only for
     *         hasOneThrough / hasManyThrough. pivotModel / accessor are non-null only when
     *         an explicit `->using(Pivot::class)` / `->as('alias')` chain mutation was
     *         detected with a statically resolvable argument. nullable is true when the body
     *         also has a null exit, so a call can return null.
     */
    public static function parse(Codebase $codebase, string $className, string $methodName, ?string $receiverClass = null, bool $allowPropertyDelegation = true): ?array
    {
        $parsed = self::parseBody($codebase, $className, $methodName, $receiverClass);
        // Keep registration out of recursion and the parser cache, including during model warm-up.
        foreach ($parsed['proof']['propertyTargets'] ?? [] as $target => $_) {
            if (!$allowPropertyDelegation || !ModelMetadataRegistry::for($target) instanceof ModelMetadata) {
                return null;
            }
        }

        return $parsed;
    }

    /** @return ?ParsedRelation */
    private static function parseBody(Codebase $codebase, string $className, string $methodName, ?string $receiverClass): ?array
    {
        // A delegated `$this->other()` dispatches on the receiver, so one body can resolve per receiver.
        $receiverClass ??= $className;
        $cacheKey = $receiverClass . '>' . $className . '::' . $methodName;

        if (\array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        if (isset(self::$resolving[$cacheKey])) {
            return null;
        }

        self::$resolving[$cacheKey] = true;
        try {
            $result = self::doParse($codebase, $className, $methodName, $receiverClass);
        } finally {
            unset(self::$resolving[$cacheKey]);
        }

        self::$cache[$cacheKey] = $result;

        return $result;
    }

    /**
     * @return ?ParsedRelation
     */
    private static function doParse(Codebase $codebase, string $className, string $methodName, string $receiverClass): ?array
    {
        $methodId = MethodIdentifier::wrap($className . '::' . $methodName);
        $context = ClassMethodResolver::resolve($codebase, $methodId);
        $scopeClass = $className;

        if ($context === null) {
            // `$this->hasMany()` in a model body dispatches here too. The factories never build a
            // fixed relation, and reading them re-parses vendor HasRelationships.php (Psalm does not
            // cache vendor statements), so skip them before the trait lookup.
            if (isset(self::FACTORY_TO_RELATION[\strtolower($methodName)])) {
                return null;
            }

            // A trait method has no storage on the composing class: read the body from the trait,
            // but bind `self` to the class that composes it.
            $located = self::locateMethod($codebase, $methodId);
            if ($located === null || !$located['isTrait'] || !$located['relationTyped']) {
                return null;
            }

            $context = ClassMethodResolver::resolve($codebase, $located['declaring']);
            if ($context === null) {
                return null;
            }

            $scopeClass = $located['appearingClass'];
        }

        $stmts = $context['classMethod']->stmts;
        if ($stmts === null) {
            return null;
        }

        // Resolve the parent FQCN once so `parent::class` in factory args can be substituted
        // without re-querying class storage per occurrence. See resolveClassConstFetch() for
        // the trade-off.
        $parentClass = self::resolveParentClass($codebase, $scopeClass);

        $topLevelReturn = null;
        foreach ($stmts as $stmt) {
            if ($stmt instanceof PhpParser\Node\Stmt\Return_) {
                $topLevelReturn = $stmt;
                break;
            }
        }

        // Without a top-level return the body may fall through to an implicit null.
        if (!$topLevelReturn instanceof PhpParser\Node\Stmt\Return_) {
            return null;
        }

        $topLevel = $topLevelReturn->expr;

        $methodStorage = $context['methodStorage'];
        $result = null;
        if ($topLevel instanceof PhpParser\Node\Expr && !self::isNullExit($topLevel)) {
            // Fail fast for the common non-relation method before walking the whole body.
            $result = self::parseReturn($codebase, $topLevel, $methodStorage->return_type, $methodStorage->signature_return_type, $scopeClass, $parentClass, $receiverClass);
            if ($result === null) {
                return null;
            }
        }

        // An early return (in an `if`, a loop, ...) may build another relation, so every return
        // must resolve to the same one. Null exits (`return;` / `return null;`) only make the call
        // nullable: Laravel's property access throws on them rather than yielding another type.
        $collector = new BodyReturnCollectorVisitor(bailOnBareReturn: false);
        $traverser = new PhpParser\NodeTraverser();
        $traverser->addVisitor($collector);
        $traverser->traverse($stmts);

        $nullable = $collector->hasBareReturn();

        foreach ($collector->getReturnExpressions() as $expr) {
            if (self::isNullExit($expr)) {
                $nullable = true;
                continue;
            }

            if ($expr === $topLevel) {
                continue;
            }

            $parsed = self::parseReturn($codebase, $expr, $methodStorage->return_type, $methodStorage->signature_return_type, $scopeClass, $parentClass, $receiverClass);
            if ($parsed === null || ($result !== null && self::withoutPivotShape($parsed) !== self::withoutPivotShape($result))) {
                return null;
            }

            // Returns that differ only in their pivot shape still build the same relation, without one.
            $result = $result === null || $parsed === $result ? $parsed : self::mergePivotShapes($result, $parsed);
        }

        if ($result === null) {
            return null;
        }

        $result['nullable'] = $nullable;

        return $result;
    }

    /**
     * @param ParsedRelation $parsed
     * @return ParsedRelation
     * @psalm-pure
     */
    private static function withoutPivotShape(array $parsed): array
    {
        $parsed['pivotColumns'] = [];
        $parsed['pivotTable'] = null;
        $parsed['pivotVisible'] = false;
        $parsed['proof'] = ['receiver' => false, 'pivot' => false, 'accessor' => false];

        return $parsed;
    }

    /**
     * Two returns that differ only in their pivot shape: no columns, but a refusal on either one stands and the
     * chain is visible only when both are, so a delegating `->withTimestamps()` cannot undo either.
     *
     * @param ParsedRelation $first
     * @param ParsedRelation $second
     * @return ParsedRelation
     * @psalm-pure
     */
    private static function mergePivotShapes(array $first, array $second): array
    {
        $proof = [
            'receiver' => $first['proof']['receiver'] && $second['proof']['receiver'],
            'pivot' => $first['proof']['pivot'] && $second['proof']['pivot'],
            'accessor' => $first['proof']['accessor'] && $second['proof']['accessor'],
            'propertyTargets' => ($first['proof']['propertyTargets'] ?? []) + ($second['proof']['propertyTargets'] ?? []),
        ];
        // A difference in diagnostic proof alone must not change the inferred shape.
        $second['proof'] = $first['proof'];
        if ($first !== $second) {
            $first['pivotColumns'] = [];
            $first['pivotTable'] = $first['pivotTable'] === false || $second['pivotTable'] === false ? false : null;
            $first['pivotVisible'] = $first['pivotVisible'] && $second['pivotVisible'];
        }

        $first['proof'] = $proof;

        return $first;
    }

    /**
     * @psalm-mutation-free
     */
    private static function isNullExit(PhpParser\Node\Expr $expr): bool
    {
        return $expr instanceof PhpParser\Node\Expr\ConstFetch && \strtolower($expr->name->name) === 'null';
    }

    /**
     * @return ?ParsedRelation
     */
    private static function parseReturn(
        Codebase $codebase,
        PhpParser\Node\Expr $expr,
        ?Union $docblockReturn,
        ?Union $nativeReturn,
        string $scopeClass,
        ?string $parentClass,
        string $receiverClass,
    ): ?array {
        $pivotModel = null;
        $accessor = null;
        $pivotProof = [];
        $chain = [];
        $parsed = self::findRelationCallInExpr($expr, $scopeClass, $parentClass, $pivotModel, $accessor, $pivotProof, $chain);
        if ($parsed !== null) {
            $parsed = self::collectPivotColumns($codebase, $parsed, $expr, $scopeClass, $parentClass, $receiverClass);

            return self::applyDirectChain($codebase, $parsed, $chain, $docblockReturn, $nativeReturn);
        }

        return self::parseDelegation(
            $codebase,
            $expr,
            $docblockReturn ?? $nativeReturn,
            $scopeClass,
            $parentClass,
            $receiverClass,
        );
    }

    /**
     * The relation a `Model::resolveRelationUsing()` closure builds when Laravel's `__call()` runs it as
     * `$resolver($this)` on an instance of `$receiverClass`, with the return the closure declares when the relation
     * rests on that declaration alone. The closure's first parameter must be declared with a type the receiver
     * satisfies. Its body, an arrow function or a lone `return`, must call one relation factory directly on that
     * parameter (both arms of a `?:` the same one, the condition leaving the parameter alone), else the closure
     * must declare exactly one Laravel relation class. `self` binds to the class the closure was written in; a
     * closure that names `static` declines, as its called class may be another one. Every model the relation names
     * must be a scanned model. Null declines.
     *
     * @return ?array{0: ParsedRelation, 1: ?Union}
     */
    public static function parseResolver(Codebase $codebase, \Closure $resolver, string $receiverClass): ?array
    {
        $reflection = new \ReflectionFunction($resolver);
        $scopeClass = $reflection->getClosureScopeClass()?->getName();
        $parentClass = $scopeClass === null ? null : self::resolveParentClass($codebase, $scopeClass);
        $param = $reflection->getParameters()[0] ?? null;
        if (
            $param === null
            || $param->isVariadic()
            || $reflection->getNumberOfRequiredParameters() > 1
            || !self::acceptsModel($codebase, $param->getType(), $receiverClass, $scopeClass, $parentClass)
        ) {
            return null;
        }

        $source = CachedClosureTypeFactory::locate($reflection);
        $receiverVar = $source[2]->params[0]->var ?? null;
        if ($source === null || !$receiverVar instanceof PhpParser\Node\Expr\Variable || !\is_string($receiverVar->name)) {
            return null;
        }

        [$doc, $aliases, $node] = $source;
        $declared = ClosureTypeFactory::declaredReturn($reflection, $doc, $aliases);
        $usesStatic = (new PhpParser\NodeFinder())->findFirst(
            $node instanceof PhpParser\Node\Expr\ArrowFunction ? [$node->expr] : $node->stmts,
            static fn(PhpParser\Node $inner): bool => $inner instanceof PhpParser\Node\Name && $inner->toLowerString() === 'static',
        );
        if ($usesStatic instanceof PhpParser\Node || ($declared instanceof Union && !self::usableDeclaration($declared, null))) {
            return null;
        }

        $declared = $declared instanceof Union ? TypeExpander::expandUnion($codebase, $declared, $scopeClass, $scopeClass, $parentClass) : null;

        // A longer body may reassign the parameter before it builds the relation.
        $lone = $node instanceof PhpParser\Node\Expr\Closure && \count($node->stmts) === 1 ? $node->stmts[0] : null;
        $body = $node instanceof PhpParser\Node\Expr\ArrowFunction ? $node->expr : ($lone instanceof PhpParser\Node\Stmt\Return_ ? $lone->expr : null);
        $returns = $body instanceof PhpParser\Node\Expr ? [$body] : [];

        $result = null;
        while (($expr = \array_shift($returns)) !== null) {
            if ($expr instanceof PhpParser\Node\Expr\Ternary && $expr->if instanceof PhpParser\Node\Expr) {
                if (!self::onlyReads($expr->cond, $receiverVar->name)) {
                    $result = null;
                    break;
                }

                \array_push($returns, $expr->if, $expr->else);
                continue;
            }

            $pivotModel = null;
            $accessor = null;
            $pivotProof = [];
            $chain = [];
            $parsed = self::findRelationCallInExpr($expr, $scopeClass, $parentClass, $pivotModel, $accessor, $pivotProof, $chain, $receiverVar->name);
            $parsed = $parsed === null ? null : self::applyDirectChain(
                $codebase,
                self::collectPivotColumns($codebase, $parsed, $expr, $scopeClass, $parentClass, $receiverClass),
                $chain,
                $declared,
                null,
            );
            if ($parsed === null || ($result !== null && self::withoutPivotShape($parsed) !== self::withoutPivotShape($result))) {
                $result = null;
                break;
            }

            $result = $result === null || $parsed === $result ? $parsed : self::mergePivotShapes($result, $parsed);
        }

        if ($result !== null) {
            return self::namesScannedModels($codebase, $result) ? [$result, null] : null;
        }

        // A body that proves nothing leaves the closure's declared return, a contract like a declared method's: the
        // call returns it as declared, declaring model included, since the body may build the relation on another
        // object.
        $result = self::declaredRelation($declared);

        return $result !== null && $declared instanceof Union && self::usableDeclaration($declared, $codebase) && self::namesScannedModels($codebase, $result)
            ? [$result, $declared]
            : null;
    }

    /**
     * Whether a declared return names no `static` / `$this` (whose called class may differ from the class the closure
     * was written in), generic arguments included. With `$codebase`, for the declared tier that returns the
     * declaration itself, also whether it holds only scanned named objects and literal strings (the pivot accessor).
     *
     * @psalm-capabilities read-props
     */
    private static function usableDeclaration(Union $type, ?Codebase $codebase): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if (
                $atomic instanceof TNamedObject && ($atomic->is_static || \strtolower($atomic->value) === 'static')
                || $codebase instanceof Codebase && ($atomic instanceof TNamedObject && $atomic->extra_types === []
                    ? !ClassLineage::storage($codebase, $atomic->value) instanceof ClassLikeStorage
                    : !$atomic instanceof TLiteralString)
            ) {
                return false;
            }

            foreach ($atomic instanceof TGenericObject ? $atomic->type_params : [] as $param) {
                if (!self::usableDeclaration($param, $codebase)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Whether a `?:` condition provably leaves the closure's parameter `$var` alone: it only reads variables,
     * properties, array keys, constants and scalars, combines them without assigning, and calls methods that are not
     * handed the bare parameter (by reference, possibly). Any function call, assignment, `new`, closure, nested `?:`
     * or variable variable is not proven.
     */
    private static function onlyReads(?PhpParser\Node $node, string $var): bool
    {
        $call = $node instanceof PhpParser\Node\Expr\MethodCall || $node instanceof PhpParser\Node\Expr\NullsafeMethodCall || $node instanceof PhpParser\Node\Expr\StaticCall;
        if ($call && ($node->isFirstClassCallable() || \array_filter(
            $node->getArgs(),
            static fn(PhpParser\Node\Arg $arg): bool => $arg->value instanceof PhpParser\Node\Expr\Variable && $arg->value->name === $var
                || !self::onlyReads($arg->value, $var),
        ) !== [])) {
            return false;
        }

        return match (true) {
            !$node instanceof PhpParser\Node,
            $node instanceof PhpParser\Node\Name,
            $node instanceof PhpParser\Node\Identifier,
            $node instanceof PhpParser\Node\Expr\ConstFetch,
            $node instanceof PhpParser\Node\Scalar && !$node instanceof PhpParser\Node\Scalar\InterpolatedString => true,
            $node instanceof PhpParser\Node\Expr\Variable => \is_string($node->name),
            $node instanceof PhpParser\Node\Expr\PropertyFetch,
            $node instanceof PhpParser\Node\Expr\NullsafePropertyFetch,
            $node instanceof PhpParser\Node\Expr\MethodCall,
            $node instanceof PhpParser\Node\Expr\NullsafeMethodCall => self::onlyReads($node->var, $var) && self::onlyReads($node->name, $var),
            $node instanceof PhpParser\Node\Expr\StaticPropertyFetch,
            $node instanceof PhpParser\Node\Expr\ClassConstFetch,
            $node instanceof PhpParser\Node\Expr\StaticCall => self::onlyReads($node->class, $var) && self::onlyReads($node->name, $var),
            $node instanceof PhpParser\Node\Expr\ArrayDimFetch => self::onlyReads($node->var, $var) && self::onlyReads($node->dim, $var),
            $node instanceof PhpParser\Node\Expr\BinaryOp => self::onlyReads($node->left, $var) && self::onlyReads($node->right, $var),
            $node instanceof PhpParser\Node\Expr\BooleanNot,
            $node instanceof PhpParser\Node\Expr\UnaryMinus,
            $node instanceof PhpParser\Node\Expr\UnaryPlus,
            $node instanceof PhpParser\Node\Expr\Cast,
            $node instanceof PhpParser\Node\Expr\Empty_ => self::onlyReads($node->expr, $var),
            $node instanceof PhpParser\Node\Expr\Isset_ => \array_filter($node->vars, static fn(PhpParser\Node\Expr $read): bool => !self::onlyReads($read, $var)) === [],
            $node instanceof PhpParser\Node\Expr\Instanceof_ => self::onlyReads($node->expr, $var) && self::onlyReads($node->class, $var),
            default => false,
        };
    }

    /**
     * Whether the related model (and a through relation's intermediate, a `->using()` pivot) is known and scanned: a
     * class named only at runtime proves nothing, and `self::class` written in a service provider is no model.
     *
     * @param ParsedRelation $parsed
     * @psalm-mutation-free
     */
    private static function namesScannedModels(Codebase $codebase, array $parsed): bool
    {
        $through = $parsed['relationClass'] === HasOneThrough::class || $parsed['relationClass'] === HasManyThrough::class;
        if ($parsed['relatedModel'] === null || ($through && $parsed['intermediateModel'] === null)) {
            return false;
        }

        foreach ([$parsed['relatedModel'], $parsed['intermediateModel'], $parsed['pivotModel']] as $class) {
            if ($class !== null && !ClassLineage::isA($codebase, $class, Model::class)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The relation a closure declares to return (already expanded): exactly one of Laravel's relation classes. The
     * declaring slot is not read: Laravel passes the receiver, which the caller binds. Nothing is proven for
     * diagnostics: no `$this` factory call is read.
     *
     * @return ?ParsedRelation
     * @psalm-pure
     */
    private static function declaredRelation(?Union $declared): ?array
    {
        $atomic = $declared?->isSingleAtomic() === true ? $declared->getSingleAtomic() : null;
        $relationClass = $atomic instanceof TNamedObject ? \array_search(\strtolower($atomic->value), \array_map(\strtolower(...), self::FACTORY_TO_RELATION), true) : false;
        if (!$atomic instanceof TNamedObject || $relationClass === false) {
            return null;
        }

        $relationClass = self::FACTORY_TO_RELATION[$relationClass];
        $params = $atomic instanceof TGenericObject ? $atomic->type_params : [];
        $through = $relationClass === HasOneThrough::class || $relationClass === HasManyThrough::class;
        $pivotAware = \is_a($relationClass, BelongsToMany::class, true);
        $accessor = $pivotAware && ($params[3] ?? null)?->isSingleStringLiteral() ? $params[3]->getSingleStringLiteral()->value : null;

        return [
            'relationClass' => $relationClass,
            'relatedModel' => self::singleNamedClass($params[0] ?? null),
            'intermediateModel' => $through ? self::singleNamedClass($params[1] ?? null) : null,
            'pivotModel' => $pivotAware ? self::singleNamedClass($params[2] ?? null) : null,
            'accessor' => $accessor,
            'pivotColumns' => [],
            'pivotTable' => null,
            'pivotVisible' => false,
            'proof' => ['receiver' => false, 'pivot' => false, 'accessor' => false],
            'nullable' => false,
        ];
    }

    /** @psalm-pure */
    private static function singleNamedClass(?Union $type): ?string
    {
        $atomic = $type?->isSingleAtomic() === true ? $type->getSingleAtomic() : null;

        return $atomic instanceof TNamedObject && !$atomic->extra_types && !$atomic instanceof TGenericObject ? $atomic->value : null;
    }

    /**
     * Whether Laravel can pass an instance of `$receiverClass` to a parameter of this declared type: `mixed` /
     * `object`, or one class the receiver is (`self` / `parent` name the closure's scope class / its parent).
     * Anything else may be a TypeError at runtime; an untyped parameter declines too (as in Larastan), the closure
     * then states nothing about the model it serves.
     *
     * @psalm-capabilities read-props
     */
    private static function acceptsModel(Codebase $codebase, ?\ReflectionType $type, string $receiverClass, ?string $scopeClass, ?string $parentClass): bool
    {
        if (!$type instanceof \ReflectionNamedType) {
            return false;
        }

        $name = $type->getName();
        if ($type->isBuiltin()) {
            return $name === 'mixed' || $name === 'object';
        }

        $name = match (\strtolower($name)) {
            'self' => $scopeClass,
            'parent' => $parentClass,
            default => $name,
        };

        /** @var ?class-string $name a non-builtin named type is a class name */
        return $name !== null && ClassLineage::isA($codebase, $receiverClass, $name);
    }

    /**
     * Add the `->withPivot(...)` / `->withTimestamps(...)` columns of a direct BelongsToMany / MorphToMany
     * factory chain and the pivot table; the factory runs on the receiver, so its class names the default table.
     *
     * @param ParsedRelation $parsed
     * @return ParsedRelation
     */
    private static function collectPivotColumns(
        Codebase $codebase,
        array $parsed,
        PhpParser\Node\Expr $expr,
        ?string $scopeClass,
        ?string $parentClass,
        string $receiverClass,
    ): array {
        if (!\is_a($parsed['relationClass'], BelongsToMany::class, true)) {
            return $parsed;
        }

        $chain = PivotColumnResolver::readChain(
            $codebase,
            $expr,
            $receiverClass,
            $parsed['relatedModel'],
            static fn(PhpParser\Node\Expr\MethodCall $using): ?string => self::firstClassStringArg($using, $scopeClass, $parentClass),
        );
        $parsed['pivotColumns'] = $chain['columns'];
        // Resolved without columns too: a delegating `$this->rel()->withPivot()` reads it.
        $parsed['pivotTable'] = $chain['table'];
        $parsed['pivotVisible'] = $chain['visible'];
        // Without using(), a table that may name a pivot model leaves the pivot class unknown.
        $parsed['proof']['pivot'] ??= $chain['tableKnown'];

        return $parsed;
    }

    /**
     * Resolve a returned `$this->other()->chain()` or `$this->property->other()` to other()'s relation. Each condition proves
     * the runtime result is that relation with the same generics:
     * - the method declares exactly that relation class (`->one()` would change it);
     * - every chain call keeps the relation (`->when()` / `->getRelated()` may replace it);
     * - an outer `->using()` / `->as()` is statically resolvable; it runs after other()'s own, so it wins.
     *
     * @return ?ParsedRelation
     */
    private static function parseDelegation(
        Codebase $codebase,
        PhpParser\Node\Expr $expr,
        ?Union $declaredReturnType,
        string $scopeClass,
        ?string $parentClass,
        string $receiverClass,
    ): ?array {
        $declaredClass = self::singleDeclaredClass($declaredReturnType);
        if ($declaredClass === null) {
            return null;
        }

        /** @var list<array{lowercase-string, PhpParser\Node\Expr\MethodCall}> $chain outermost call first */
        $chain = [];
        while ($expr instanceof PhpParser\Node\Expr\MethodCall && $expr->name instanceof PhpParser\Node\Identifier) {
            $name = \strtolower($expr->name->name);
            if ($expr->var instanceof PhpParser\Node\Expr\Variable && $expr->var->name === 'this') {
                $parsed = self::parseDelegatedTarget($codebase, $scopeClass, $receiverClass, $name);
            } elseif ($expr->var instanceof PhpParser\Node\Expr\PropertyFetch
                && $expr->var->var instanceof PhpParser\Node\Expr\Variable && $expr->var->var->name === 'this'
                && $expr->var->name instanceof PhpParser\Node\Identifier && !isset(self::FACTORY_TO_RELATION[$name])
            ) {
                $parsed = self::parsePropertyTarget($codebase, $scopeClass, $receiverClass, $expr->var->name->name, $name);
            } else {
                $chain[] = [$name, $expr];
                $expr = $expr->var;
                continue;
            }

            return $parsed !== null && \strcasecmp($parsed['relationClass'], $declaredClass) === 0
                ? self::applyChain($codebase, $parsed, $chain, $scopeClass, $parentClass, $parsed['bindingClass'] ?? $receiverClass)
                : null;
        }

        return null;
    }

    /**
     * @param ParsedRelation $parsed
     * @param list<array{lowercase-string, PhpParser\Node\Expr\MethodCall}> $chain
     * @return ?ParsedRelation
     */
    private static function applyChain(
        Codebase $codebase,
        array $parsed,
        array $chain,
        string $scopeClass,
        ?string $parentClass,
        string $receiverClass,
    ): ?array {
        // MorphToMany extends BelongsToMany; both carry the pivot / accessor slots.
        $pivotAware = \is_a($parsed['relationClass'], BelongsToMany::class, true);
        $pivotModel = null;
        $accessor = null;
        $pivotColumns = [];
        // A delegated chain is visible only when the target's own chain is and every outer link keeps the relation.
        $visible = $parsed['pivotVisible'];

        foreach ($chain as [$name, $call]) {
            $visible = $visible && ($name === 'using' || PivotColumnResolver::keepsPivot($name));
            // The outermost mutator runs last, so it wins; a dynamic argument leaves the slot unknown.
            if ($pivotAware && $name === 'using') {
                $pivotModel ??= self::firstClassStringArg($call, $scopeClass, $parentClass);
                if ($pivotModel === null) {
                    return null;
                }
            } elseif ($pivotAware && $name === 'as') {
                $accessor ??= self::firstStringLiteralArg($call);
                if ($accessor === null) {
                    return null;
                }
            } elseif ($pivotAware && \in_array($name, ['withpivot', 'withtimestamps'], true)) {
                $pivotColumns = [...PivotColumnResolver::callColumns($codebase, $call, $name, $receiverClass), ...$pivotColumns];
            } else {
                if (self::chainCallKeepsRelation($codebase, $parsed['relationClass'], $name, $preservesReceiver) !== true) {
                    return null;
                }

                $parsed['proof']['receiver'] = $parsed['proof']['receiver'] && $preservesReceiver;
            }
        }

        $parsed['pivotModel'] = $pivotModel ?? $parsed['pivotModel'];
        $parsed['accessor'] = $accessor ?? $parsed['accessor'];
        $parsed['pivotColumns'] = [...$parsed['pivotColumns'], ...$pivotColumns];
        $parsed['pivotVisible'] = $visible;
        // A proven outer mutator replaces just its own slot; it cannot establish the factory's origin.
        $parsed['proof']['pivot'] = $pivotModel !== null || $parsed['proof']['pivot'];
        $parsed['proof']['accessor'] = $accessor !== null || $parsed['proof']['accessor'];

        return $parsed;
    }

    /**
     * Resolve `$this->$methodName()` as PHP dispatches it: a private method of the calling scope
     * (the class declaring or composing the body) binds lexically; anything else dispatches on the
     * receiver, so a child override wins.
     *
     * @return ?ParsedRelation
     */
    private static function parseDelegatedTarget(
        Codebase $codebase,
        string $scopeClass,
        string $receiverClass,
        string $methodName,
    ): ?array {
        $target = self::lexicalPrivateTarget($codebase, $scopeClass, $methodName);
        if ($target === null) {
            $target = self::locateMethod($codebase, MethodIdentifier::wrap($receiverClass . '::' . $methodName));
            // Someone else's private method is not callable from this scope.
            if ($target === null || $target['private']) {
                return null;
            }
        }

        return self::parseLocatedTarget($codebase, $target, $receiverClass, $methodName);
    }

    /**
     * @return ?LocatedRelationMethod
     * @psalm-capabilities read-props
     */
    private static function lexicalPrivateTarget(Codebase $codebase, string $scopeClass, string $methodName): ?array
    {
        $target = self::locateMethod($codebase, MethodIdentifier::wrap($scopeClass . '::' . $methodName));

        return $target !== null && $target['private'] && \strcasecmp($target['appearingClass'], $scopeClass) === 0 ? $target : null;
    }

    /** @return ?ParsedRelation */
    private static function parsePropertyTarget(
        Codebase $codebase,
        string $scopeClass,
        string $receiverClass,
        string $property,
        string $methodName,
    ): ?array {
        $type = self::propertyReadType($codebase, $scopeClass, $receiverClass, $property);
        $atomic = $type?->isSingleAtomic() ? $type->getSingleAtomic() : null;
        if (!$atomic instanceof TNamedObject || $atomic instanceof TGenericObject || $atomic->is_static || $atomic->extra_types !== []) {
            return null;
        }

        $model = ClassLineage::storage($codebase, $atomic->value);
        if (!$model instanceof ClassLikeStorage || !$model->populated || !$model->final || $model->abstract
            || $model->template_types !== null || !ClassLineage::isA($codebase, $model->name, Model::class)
        ) {
            return null;
        }

        // A public child method can still be shadowed by a private method in the caller's scope.
        /** @psalm-var class-string $scopeClass */
        $target = $scopeClass !== $model->name && ClassLineage::isA($codebase, $model->name, $scopeClass)
            ? self::lexicalPrivateTarget($codebase, $scopeClass, $methodName) : null;
        $target ??= self::locateMethod($codebase, MethodIdentifier::wrap($model->name . '::' . $methodName));
        if ($target === null || !$target['publicInstance'] || ModelRelationReturnTypeHandler::declaresPivotShape($codebase, $target['declaring'], isDeclaration: true)) {
            return null;
        }

        $parsed = self::parseLocatedTarget($codebase, $target, $model->name, $methodName);
        if ($parsed === null || !$parsed['proof']['receiver']) {
            return null;
        }

        $parsed['bindingClass'] ??= $model->name;
        /** @psalm-var ?class-string $related */
        $related = $parsed['relatedModel'];
        // An ancestor may be the lexical result of parsing static::class, not the related model at runtime.
        if ($related !== null && \strcasecmp(ClassLineage::canonicalName($codebase, $related), $parsed['bindingClass']) !== 0
            && ClassLineage::isA($codebase, $parsed['bindingClass'], $related)
        ) {
            return null;
        }

        $parsed['proof']['propertyTargets'][$model->name] = true;

        return $parsed;
    }

    private static function propertyReadType(Codebase $codebase, string $scopeClass, string $receiverClass, string $property): ?Union
    {
        $host = ClassLineage::storage($codebase, $receiverClass);
        if (!$host instanceof ClassLikeStorage || !$host->populated) {
            return null;
        }

        // A private property binds to the lexical scope even if a child shadows it.
        $scope = $scopeClass !== $receiverClass ? ClassLineage::storage($codebase, $scopeClass) : null;
        $actual = $scope instanceof ClassLikeStorage ? self::declaredProperty($codebase, $scope, $property) : null;
        if ($scope instanceof ClassLikeStorage && $actual?->visibility === ClassLikeAnalyzer::VISIBILITY_PRIVATE) {
            $host = $scope;
        } else {
            $actual = self::declaredProperty($codebase, $host, $property);
        }

        // Do not query providers: relation parsing can run while the model registry is warming up.
        $pseudo = $host->pseudo_property_get_types['$' . $property] ?? null;
        if (!$actual instanceof PropertyStorage) {
            return isset($host->declaring_property_ids[$property]) ? null : $pseudo;
        }

        if ($actual->is_static || $actual->hook_get instanceof PropertyHookStorage || $actual->hook_set instanceof PropertyHookStorage
            || ($actual->visibility === ClassLikeAnalyzer::VISIBILITY_PRIVATE
                && ($host->appearing_property_ids[$property] ?? null) !== $scopeClass . '::$' . $property)
        ) {
            return null;
        }

        $read = $actual->type;
        $signature = $actual->signature_type;
        if (!$read instanceof Union || ($pseudo instanceof Union && $pseudo->getId() !== $read->getId())
            || ($signature instanceof Union && $signature !== $read
                && ($signature->isNullable() || !UnionTypeComparator::isContainedBy($codebase, $read, $signature)))
        ) {
            return null;
        }

        return $read;
    }

    /** @psalm-mutation-free */
    private static function declaredProperty(Codebase $codebase, ClassLikeStorage $host, string $property): ?PropertyStorage
    {
        $declaring = $host->declaring_property_ids[$property] ?? null;

        return $declaring === null ? null : (ClassLineage::storage($codebase, $declaring)->properties[$property] ?? null);
    }

    /**
     * @param LocatedRelationMethod $target
     * @return ?ParsedRelation
     */
    private static function parseLocatedTarget(Codebase $codebase, array $target, string $receiverClass, string $methodName): ?array
    {
        if (!$target['relationTyped']) {
            return null;
        }

        // A trait body parses through its composing class so `self` binds there.
        $bodyClass = $target['isTrait'] ? $target['appearingClass'] : $target['declaring']->fq_class_name;

        // A nullable target would leave the delegating chain calling into null.
        $parsed = self::parseBody($codebase, $bodyClass, $methodName, $receiverClass);

        return $parsed !== null && !$parsed['nullable']
            && (!isset($parsed['bindingClass']) || !ModelRelationReturnTypeHandler::declaresPivotShape($codebase, $target['declaring'], isDeclaration: true))
            ? $parsed : null;
    }

    /**
     * Whether a chain call returns the relation itself: true when the method Laravel dispatches
     * returns just `$this` / `static` (a real method on the relation, else what Relation::__call
     * forwards to: Eloquent builder, then query builder), false when it returns something else.
     * null when no such method resolves (scopes, macros, custom builder methods).
     *
     * @param class-string<Relation> $relationClass
     * @param-out bool $preservesReceiver true only for a real relation method; a macro can intercept forwarding
     */
    private static function chainCallKeepsRelation(Codebase $codebase, string $relationClass, string $methodName, ?bool &$preservesReceiver): ?bool
    {
        $preservesReceiver = false;
        // The Conditionable stub types these `$this` to keep chains, but they return the
        // callback's result whenever it is not null.
        if ($methodName === 'when' || $methodName === 'unless') {
            return false;
        }

        $onRelation = ReturnTypeResolver::declaredMethodReturnsOnlySelf($codebase, $relationClass, $methodName, false);
        if ($onRelation !== null) {
            // Some fluent methods (e.g. latest()) exist only in the stub and still go through __call.
            $preservesReceiver = $onRelation
                && \method_exists($relationClass, $methodName)
                && (new \ReflectionMethod($relationClass, $methodName))->isPublic();

            return $onRelation;
        }

        $onEloquent = ReturnTypeResolver::declaredMethodReturnsOnlySelf($codebase, EloquentBuilder::class, $methodName, true);
        if ($onEloquent === null && ReturnTypeResolver::declaredMethodReturnsOnlySelf($codebase, QueryBuilder::class, $methodName, true) === null) {
            return null;
        }

        // Relation::forwardDecoratedCallTo() maps only the query itself back to the relation, so a
        // method returning a clone escapes it. Eloquent\Builder::__call() returns the base query's
        // result for its passthru methods and discards it (returning itself) for the rest, so a
        // method only the base query declares keeps the relation whatever it declares to return.
        if (\in_array($methodName, self::NEW_INSTANCE_METHODS, true) || self::isPassthru($methodName)) {
            return false;
        }

        return $onEloquent ?? true;
    }

    /**
     * Read from the running Laravel rather than copied: the list grows between releases.
     */
    private static function isPassthru(string $lowerMethodName): bool
    {
        self::$passthru ??= \array_values((array) (new \ReflectionProperty(EloquentBuilder::class, 'passthru'))->getDefaultValue());

        return \in_array($lowerMethodName, self::$passthru, true);
    }

    /**
     * Follow a direct factory chain (innermost call first) to the relation class it produces: `one()`
     * converts it, a call that provably returns something else declines, and a call that does not
     * resolve (scope / macro via `__call`) is accepted as keeping the relation. A declaration none
     * of whose alternatives admits the result also declines.
     *
     * @param ParsedRelation $parsed
     * @param list<lowercase-string> $chain outermost call first
     * @return ?ParsedRelation
     */
    private static function applyDirectChain(Codebase $codebase, array $parsed, array $chain, ?Union $docblockType, ?Union $nativeType): ?array
    {
        foreach (\array_reverse($chain) as $name) {
            $sibling = $name === 'one' ? self::singleResultSibling($parsed['relationClass']) : null;
            if ($sibling !== null) {
                $parsed['relationClass'] = $sibling;
            } else {
                if (self::chainCallKeepsRelation($codebase, $parsed['relationClass'], $name, $preservesReceiver) === false) {
                    return null;
                }

                $parsed['proof']['receiver'] = $parsed['proof']['receiver'] && $preservesReceiver;
            }
        }

        return self::declarationAdmits($docblockType, $parsed['relationClass']) && self::declarationAdmits($nativeType, $parsed['relationClass']) ? $parsed : null;
    }

    /**
     * Whether the declared return type leaves room for $relationClass: no declaration, `mixed` /
     * `object`, a template whose bound leaves room, or a plain class it is / extends (`null` aside).
     * Scalars and intersections never admit it.
     *
     * @psalm-pure
     */
    private static function declarationAdmits(?Union $declared, string $relationClass): bool
    {
        if (!$declared instanceof Union) {
            return true;
        }

        foreach ($declared->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if ($atomic instanceof TMixed || $atomic::class === TObject::class) {
                return true;
            }

            if ($atomic instanceof TTemplateParam && !$atomic->extra_types && self::declarationAdmits($atomic->as, $relationClass)) {
                return true;
            }

            if ($atomic instanceof TNamedObject && !$atomic->extra_types) {
                /** @psalm-var class-string $declaredClass */
                $declaredClass = $atomic->value;
                if (\is_a($relationClass, $declaredClass, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * What `->one()` converts a *-many relation to; related / intermediate / declaring models carry over.
     *
     * @psalm-pure
     * @return ?class-string<Relation>
     */
    private static function singleResultSibling(string $relationClass): ?string
    {
        return match ($relationClass) {
            HasMany::class => HasOne::class,
            MorphMany::class => MorphOne::class,
            HasManyThrough::class => HasOneThrough::class,
            default => null,
        };
    }

    /**
     * The class named by the declared return type when it is a single class (`null` aside).
     *
     * @psalm-pure
     */
    private static function singleDeclaredClass(?Union $declared): ?string
    {
        if (!$declared instanceof Union) {
            return null;
        }

        $class = null;
        foreach ($declared->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if (!$atomic instanceof TNamedObject || $class !== null) {
                return null;
            }

            $class = $atomic->value;
        }

        return $class;
    }

    /**
     * Where $methodId's body lives (own, inherited or trait-hosted) and the class it appears in, or
     * null when that is unknown. `relationTyped` is false for a non-relation return type, so callers
     * decline before loading the AST: Psalm re-parses vendor files on every statements lookup.
     *
     * @return ?LocatedRelationMethod
     * @psalm-capabilities read-props
     */
    private static function locateMethod(Codebase $codebase, MethodIdentifier $methodId): ?array
    {
        try {
            $declaring = $codebase->methods->getDeclaringMethodId($methodId);
            $appearing = $codebase->methods->getAppearingMethodId($methodId);
            if (!$declaring instanceof MethodIdentifier || !$appearing instanceof MethodIdentifier) {
                return null;
            }

            $storage = $codebase->methods->getStorage($declaring);
            $appearingStorage = $codebase->classlike_storage_provider->get($appearing->fq_class_name);
            $isTrait = $codebase->classlike_storage_provider->get($declaring->fq_class_name)->is_trait;

            $returnType = $storage->return_type ?? $storage->signature_return_type;
            $visibility = $appearingStorage->trait_visibility_map[$methodId->method_name] ?? $storage->visibility;

            return [
                'declaring' => $declaring,
                'appearingClass' => $appearing->fq_class_name,
                'isTrait' => $isTrait,
                'private' => $visibility === ClassLikeAnalyzer::VISIBILITY_PRIVATE,
                'publicInstance' => $visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC && !$storage->is_static && !$storage->abstract,
                'relationTyped' => !$returnType instanceof Union || self::declaresRelation($returnType),
            ];
        } catch (\InvalidArgumentException|\UnexpectedValueException|UnpopulatedClasslikeException) {
            return null;
        }
    }

    /**
     * @psalm-pure
     */
    private static function declaresRelation(Union $declared): bool
    {
        foreach ($declared->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNamedObject && \is_a($atomic->value, Relation::class, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Look up the immediate parent FQCN of `$className`, or null when the class has no
     * parent (or storage isn't available). Used to substitute `parent::class` in relation
     * factory arguments. The InvalidArgumentException catch mirrors the surrounding
     * fail-soft style — a missing parent yields null and the handler defers, rather than
     * crashing the analysis run.
     */
    private static function resolveParentClass(Codebase $codebase, string $className): ?string
    {
        try {
            $storage = $codebase->classlike_storage_provider->get($className);
        } catch (\InvalidArgumentException $invalidArgumentException) {
            $codebase->progress->debug(
                "Laravel plugin: could not resolve parent class for {$className}: {$invalidArgumentException->getMessage()}\n",
            );
            return null;
        }

        return $storage->parent_class;
    }

    /**
     * Recursively search an expression for a relationship factory method call.
     * Handles both direct calls and method chains. While unwrapping the chain on the way
     * to the inner factory call, also collect any `->using(Pivot::class)` and
     * `->as('accessor')` mutations — these rebind TPivotModel / TAccessor on
     * BelongsToMany and MorphToMany — and record every call's name in $chain for
     * applyDirectChain(). A call with a dynamic method name makes the chain unprovable.
     *
     * @param ?string $pivotModel out-parameter: FQCN captured from `->using(...)` if found
     * @param ?string $accessor   out-parameter: literal string captured from `->as(...)` if found
     * @param array{using?: bool, as?: bool} $pivotProof out-parameter: whether the outermost mutator of each kind resolves
     * @param list<lowercase-string> $chain out-parameter: names of the calls above the factory, outermost first
     * @param ?string $receiverVar the variable the factory must be called on (a resolver closure's model parameter)
     * @return ?ParsedRelation
     */
    private static function findRelationCallInExpr(
        PhpParser\Node\Expr $expr,
        ?string $declaringClass,
        ?string $parentClass,
        ?string &$pivotModel,
        ?string &$accessor,
        array &$pivotProof,
        array &$chain,
        ?string $receiverVar = null,
    ): ?array {
        if (!$expr instanceof PhpParser\Node\Expr\MethodCall) {
            return null;
        }

        // A dynamic name (`->{'one'}()`) could be any method, including a class-changing one.
        if (!$expr->name instanceof PhpParser\Node\Identifier) {
            return null;
        }

        // Check if this is a relationship factory call (e.g. $this->belongsTo(...))
        $lowerName = \strtolower($expr->name->name);
        $relationClass = self::FACTORY_TO_RELATION[$lowerName] ?? null;

        if ($relationClass !== null) {
            if ($receiverVar !== null && (!$expr->var instanceof PhpParser\Node\Expr\Variable || $expr->var->name !== $receiverVar)) {
                return null;
            }

            return [
                'relationClass' => $relationClass,
                'relatedModel' => self::extractClassStringArg($expr, $lowerName, 0, 'related', $declaringClass, $parentClass),
                // Through relations carry the intermediate model as the second class-string
                // argument: hasOneThrough(Related, Intermediate) / hasManyThrough(Related, Intermediate).
                // Every other factory leaves this null.
                'intermediateModel' => \in_array($lowerName, ['hasonethrough', 'hasmanythrough'], true)
                    ? self::extractClassStringArg($expr, $lowerName, 1, 'through', $declaringClass, $parentClass)
                    : null,
                'pivotModel' => $pivotModel,
                'accessor' => $accessor,
                'pivotColumns' => [],
                'pivotTable' => null,
                'pivotVisible' => false,
                'proof' => [
                    'receiver' => $expr->var instanceof PhpParser\Node\Expr\Variable && $expr->var->name === 'this',
                    'pivot' => $pivotProof['using'] ?? null,
                    'accessor' => $pivotProof['as'] ?? true,
                ],
                'nullable' => false,
            ];
        }

        // Inference keeps the first resolvable argument. For diagnostics only the outermost
        // mutator counts, even when it is dynamic: that is the one that runs last.
        if ($lowerName === 'using') {
            $pivotModel ??= self::firstClassStringArg($expr, $declaringClass, $parentClass);
            $pivotProof['using'] ??= $pivotModel !== null;
        } elseif ($lowerName === 'as') {
            $accessor ??= self::firstStringLiteralArg($expr);
            $pivotProof['as'] ??= $accessor !== null;
        }

        $chain[] = $lowerName;

        // Not a relationship call — try the inner expression (unwrap chain).
        // e.g. for $this->belongsTo(X::class)->withDefault(), $expr->var is $this->belongsTo(X::class)
        return self::findRelationCallInExpr($expr->var, $declaringClass, $parentClass, $pivotModel, $accessor, $pivotProof, $chain, $receiverVar);
    }

    /**
     * Resolve the first argument of `->using(Pivot::class)` to its FQCN, or null when the
     * argument is dynamic (a variable, a method call, etc.). The first physical arg is
     * read regardless of whether it carries a name token — `using()` is a single-parameter
     * method, so named (`->using(class: P::class)`) and positional (`->using(P::class)`)
     * forms are both honored.
     */
    private static function firstClassStringArg(PhpParser\Node\Expr\MethodCall $call, ?string $declaringClass, ?string $parentClass): ?string
    {
        $first = $call->args[0] ?? null;
        if (!$first instanceof PhpParser\Node\Arg) {
            return null;
        }

        return self::resolveClassConstFetch($first->value, $declaringClass, $parentClass);
    }

    /**
     * Resolve the first argument of `->as('accessor')` to its literal string value, or null
     * when the argument is dynamic. Only literal scalars produce a usable TAccessor binding —
     * variables and concatenation cannot be statically pinned.
     *
     * @psalm-mutation-free
     */
    private static function firstStringLiteralArg(PhpParser\Node\Expr\MethodCall $call): ?string
    {
        $first = $call->args[0] ?? null;
        if (!$first instanceof PhpParser\Node\Arg) {
            return null;
        }

        $value = $first->value;
        if ($value instanceof PhpParser\Node\Scalar\String_) {
            return $value->value;
        }

        return null;
    }

    /**
     * Extract the class-string argument at the given position from a relationship factory call.
     *
     * Resolves named arguments (`hasManyThrough(through: Vehicle::class, related: WorkOrder::class)`)
     * by `$paramName` first, then falls back to positional lookup at `$positionalIndex` when the
     * call uses bare positional args. The two arg-naming worlds are kept separate: a positional
     * lookup ignores any arg that carries a `name` token, since named args may have shifted the
     * positions and indexing into them would mis-identify the intended arg.
     *
     * morphTo() is special: it may have no arguments (Laravel infers the type from the method name),
     * or it may have string arguments rather than a class-string. Returns null for morphTo()
     * since the related model type is polymorphic and not statically determinable.
     *
     * $positionalIndex=0 / $paramName='related' captures the related model. $positionalIndex=1 /
     * $paramName='through' captures the intermediate model on through relations.
     */
    private static function extractClassStringArg(
        PhpParser\Node\Expr\MethodCall $call,
        string $lowerMethodName,
        int $positionalIndex,
        string $paramName,
        ?string $declaringClass,
        ?string $parentClass,
    ): ?string {
        // morphTo() doesn't take a class-string<Model> as first arg — the related type is polymorphic
        if ($lowerMethodName === 'morphto') {
            return null;
        }

        $args = $call->args;

        // Named-arg form: search by param name regardless of position.
        foreach ($args as $arg) {
            if (
                $arg instanceof PhpParser\Node\Arg
                && $arg->name instanceof PhpParser\Node\Identifier
                && $arg->name->name === $paramName
            ) {
                return self::resolveClassConstFetch($arg->value, $declaringClass, $parentClass);
            }
        }

        // Positional form: only valid when the arg at $positionalIndex is itself positional
        // (named args may have shifted positions, so a positional lookup is unreliable).
        if (
            !isset($args[$positionalIndex])
            || !$args[$positionalIndex] instanceof PhpParser\Node\Arg
            || $args[$positionalIndex]->name instanceof PhpParser\Node\Identifier
        ) {
            return null;
        }

        return self::resolveClassConstFetch($args[$positionalIndex]->value, $declaringClass, $parentClass);
    }

    /**
     * Resolve a `ClassName::class` expression to the resolved FQCN, or null when the
     * expression is anything else (a variable, a method call, a string literal, etc.).
     *
     * Handles the `self` / `static` / `parent` keywords specifically. PhpParser's
     * `NameResolver` deliberately leaves them unresolved (`resolvedName` attribute is
     * null) because they are context-sensitive — without substituting them here,
     * `toString()` would return the literal keyword and the parser would emit, e.g.,
     * `HasMany<self, User>` instead of `HasMany<User, User>` (#879).
     *
     * Substitution rules:
     * - `self::class` → `$declaringClass` (always correct: PHP resolves `self` to the
     *   class where the method body is declared, or to the class composing the trait).
     * - `static::class` → `$declaringClass` (conservative). Late static binding would
     *   resolve this to the receiver's runtime class, but the parser is keyed by the
     *   declaring class only, so we cannot vary the result per binding without
     *   defeating the cache. Yields a strictly better answer than leaking `'static'`.
     * - `parent::class` → `$parentClass` (or null when the declaring class has no
     *   parent — same path as a dynamic arg, which makes the upstream handler defer).
     *   When the declaring class extends `Illuminate\Database\Eloquent\Model` directly,
     *   `parent::class` legitimately resolves to that abstract base — that matches PHP's
     *   runtime semantics; the resulting `Relation<Model, Self>` is well-formed but
     *   semantically thin. Filtering Model out here would break faithfulness to the
     *   user's source.
     */
    private static function resolveClassConstFetch(PhpParser\Node\Expr $expr, ?string $declaringClass, ?string $parentClass): ?string
    {
        if (
            !$expr instanceof PhpParser\Node\Expr\ClassConstFetch
            || !$expr->class instanceof PhpParser\Node\Name
            || !$expr->name instanceof PhpParser\Node\Identifier
            || $expr->name->name !== 'class'
        ) {
            return null;
        }

        if ($expr->class->isSpecialClassName()) {
            return match ($expr->class->toLowerString()) {
                'self', 'static' => $declaringClass,
                'parent' => $parentClass,
                default => null,
            };
        }

        // Prefer the FQCN resolved by Psalm's name-resolution pass
        /** @var string|null $resolved */
        $resolved = $expr->class->getAttribute('resolvedName');
        if (\is_string($resolved)) {
            return $resolved;
        }

        return $expr->class->toString();
    }

}
