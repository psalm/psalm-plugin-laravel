<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Facades;

use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\Call\Method\MissingMethodCallHandler;
use Psalm\Internal\Type\TypeExpander;
use Psalm\LaravelPlugin\Handlers\References\IndirectMethodReferenceHandler;
use Psalm\LaravelPlugin\Handlers\References\IndirectMethodReferenceRecorder;
use Psalm\Plugin\EventHandler\Event\MethodExistenceProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodParamsProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\StatementsSource;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Storage\MethodStorage;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Resolves `FacadeClass::method()` calls for app-owned Facade subclasses that do
 * not enumerate every forwarded method in `@method`.
 *
 * Resolution order (what we delegate vs. what we enforce):
 * - Real methods — handled natively by Psalm (`naive_method_exists` in
 *   AtomicStaticCallAnalyzer runs before our existence_provider).
 * - `@mixin` — handled natively too (AtomicStaticCallAnalyzer mixin walk); we do
 *   NOT parse `@mixin` ourselves to avoid racing Psalm's own walk.
 * - `@method` — NOT part of `naive_method_exists` (it runs with `with_pseudo=false`).
 *   Our return_type_provider would otherwise fire BEFORE `checkPseudoMethod`, so
 *   {@see resolveMethod()} short-circuits when the facade (or any ancestor) declares
 *   a matching `@method` tag.
 * - Container-resolved root class — {@see AppFacadeRegistrationHandler::tryGetFacadeRootClass()}
 *   is called while the Testbench app is known alive; the resolved class is bound into
 *   per-facade provider closures registered with Psalm. Public methods present on that class,
 *   or documented by its instance `@method` tags, are forwarded to the facade.
 *
 * For dead code detection a call through the facade is a call of the root's method, also when `@method` types it.
 * Not covered: a first-class callable `F::method(...)`, for which Psalm asks no return type provider, and a facade
 * whose root cannot be resolved. A facade that overrides `__callStatic()` counts as forwarding too.
 *
 * @internal
 */
final class FacadeMethodHandler
{
    /**
     * @var array<string, ?MethodStorage> "facade::method_lower" => resolved underlying method, or null
     */
    private static array $methodCache = [];

    /**
     * @var array<string, array<lowercase-string, MethodStorage>> facadeClass => pseudo_static_methods union from self + ancestors
     *
     * Cached per facade so the `hasPseudoStaticMethod` gate is O(1) amortised instead of
     * a per-call ancestor-chain walk.
     */
    private static array $pseudoMethodCache = [];

    public static function reset(): void
    {
        self::$methodCache = [];
        self::$pseudoMethodCache = [];
    }

    /** @param class-string $rootClass */
    public static function doesMethodExist(MethodExistenceProviderEvent $event, string $rootClass): ?bool
    {
        $source = $event->getSource();

        if (!$source instanceof StatementsSource) {
            return null;
        }

        $resolved = self::resolveMethod(
            $source->getCodebase(),
            $event->getFqClasslikeName(),
            $event->getMethodNameLowercase(),
            $rootClass,
        );

        // Null (not false) so other resolution paths keep firing — returning false
        // would actively assert the method does NOT exist and suppress @method/@mixin.
        return $resolved instanceof MethodStorage ? true : null;
    }

    /**
     * @param class-string $rootClass
     * @return list<FunctionLikeParameter>|null
     */
    public static function getMethodParams(MethodParamsProviderEvent $event, string $rootClass): ?array
    {
        $source = $event->getStatementsSource();

        if (!$source instanceof StatementsSource) {
            return null;
        }

        $storage = self::resolveMethod(
            $source->getCodebase(),
            $event->getFqClasslikeName(),
            $event->getMethodNameLowercase(),
            $rootClass,
        );

        return $storage?->params;
    }

    /** @param class-string $rootClass */
    public static function getReturnType(MethodReturnTypeProviderEvent $event, string $rootClass): ?Union
    {
        $codebase = $event->getSource()->getCodebase();

        if ($codebase->find_unused_code !== null) {
            self::recordRootCall($codebase, $event, $rootClass);
        }

        $storage = self::resolveMethod(
            $codebase,
            $event->getFqClasslikeName(),
            $event->getMethodNameLowercase(),
            $rootClass,
        );

        if (!$storage instanceof MethodStorage) {
            return null;
        }

        // AtomicStaticCallAnalyzer only commits the resolved type when the return type
        // provider yields a non-falsy Union. A method with no declared return type
        // would otherwise fall through to the UndefinedMethod path, even though
        // existence_provider claimed the method. Default to mixed so the call
        // succeeds — users can narrow via `@method` on the facade when needed.
        return $storage->return_type ?? Type::getMixed();
    }

    /**
     * The call runs the method on the root, which the container builds.
     *
     * @param class-string $rootClass
     */
    private static function recordRootCall(Codebase $codebase, MethodReturnTypeProviderEvent $event, string $rootClass): void
    {
        // For an inherited `@method` Psalm also asks the parent facade that declares it. The call runs on the child's root.
        if ($event->getCalledFqClasslikeName() !== null) {
            return;
        }

        $methodName = $event->getMethodNameLowercase();
        $facade = $codebase->classlike_storage_provider->get($event->getFqClasslikeName());

        // PHP runs an accessible method of the facade itself; a protected one goes through `__callStatic()`.
        if (isset($facade->declaring_method_ids[$methodName])) {
            return;
        }

        if (!IndirectMethodReferenceRecorder::recordForwardedCall($event, $rootClass, $methodName)) {
            IndirectMethodReferenceRecorder::recordForwardedCall($event, $rootClass, '__call');
        }

        IndirectMethodReferenceHandler::recordContainerResolution(
            $codebase,
            $event->getContext(),
            $event->getSource()->getFilePath(),
            new Union([new TNamedObject($rootClass)]),
        );
    }

    /**
     * @param class-string $rootClass
     */
    private static function resolveMethod(
        Codebase $codebase,
        string $facadeClass,
        string $methodNameLower,
        string $rootClass,
    ): ?MethodStorage {
        $key = $facadeClass . '::' . $methodNameLower;

        if (\array_key_exists($key, self::$methodCache)) {
            return self::$methodCache[$key];
        }

        // Defer to `@method` when the user declared one — their intent wins.
        //
        // This check is NOT redundant with Psalm's lookup order. For static calls,
        // AtomicStaticCallAnalyzer computes `naive_method_exists` with `$with_pseudo=false`,
        // so `@method` (pseudo_static_methods) is NOT part of the naive lookup. When our
        // return_type_provider also runs inside the `__callStatic` branch, it is consulted
        // BEFORE `checkPseudoMethod`. Without this short-circuit, a facade with
        // `@method static bool isPlus()` AND an underlying `isPlus(): string` would see our
        // `string` win over the declared `bool` — reversing user intent.
        if (self::hasPseudoStaticMethod($codebase, $facadeClass, $methodNameLower)) {
            return self::$methodCache[$key] = null;
        }

        return self::$methodCache[$key] = self::lookupPublicMethod($codebase, $rootClass, $methodNameLower);
    }

    /**
     * Test whether a facade (or any ancestor via class_implements / parent_classes / used_traits)
     * declares `@method $methodNameLower`. Psalm's Populator already merges ancestor
     * pseudo-methods into child `pseudo_static_methods`, so walking ancestors is a superset
     * kept defensively against Populator changes.
     */
    private static function hasPseudoStaticMethod(
        Codebase $codebase,
        string $facadeClass,
        string $methodNameLower,
    ): bool {
        if (!isset(self::$pseudoMethodCache[$facadeClass])) {
            self::$pseudoMethodCache[$facadeClass] = self::collectPseudoStaticMethods($codebase, $facadeClass);
        }

        return isset(self::$pseudoMethodCache[$facadeClass][$methodNameLower]);
    }

    /**
     * @return array<lowercase-string, MethodStorage>
     * @psalm-mutation-free
     */
    private static function collectPseudoStaticMethods(Codebase $codebase, string $facadeClass): array
    {
        try {
            $storage = $codebase->classlike_storage_provider->get($facadeClass);
        } catch (\InvalidArgumentException) {
            // Facade storage missing — Psalm didn't scan this class. Nothing we can do;
            // a debug log would require dropping the `@psalm-external-mutation-free`
            // annotation chain, and a missing facade here means downstream analysis has
            // already surfaced its own errors.
            return [];
        }

        $methods = $storage->pseudo_static_methods;

        $ancestors = $storage->parent_classes + $storage->class_implements + $storage->used_traits;

        foreach (\array_keys($ancestors) as $ancestorLower) {
            try {
                $ancestorStorage = $codebase->classlike_storage_provider->get($ancestorLower);
            } catch (\InvalidArgumentException) {
                // Ancestor storage may be missing (e.g. vendor class outside projectFiles).
                // Psalm's own Populator already merged the pseudo methods it had access to
                // into the child storage, so skipping here just drops the defensive walk.
                continue;
            }

            $methods += $ancestorStorage->pseudo_static_methods;
        }

        return $methods;
    }

    private static function lookupPublicMethod(
        Codebase $codebase,
        string $className,
        string $methodNameLower,
    ): ?MethodStorage {
        try {
            $storage = $codebase->classlike_storage_provider->get($className);
        } catch (\InvalidArgumentException) {
            // Root class storage missing — Psalm didn't scan the facade's resolved root
            // (e.g. vendor package outside projectFiles that we queued at scan time but
            // whose storage never landed). Silent on purpose: a warning would fire for
            // every method call on every such facade, and the facade's own @method tags
            // remain the authoritative fallback for user-visible typing.
            return null;
        }

        $declaringId = $storage->declaring_method_ids[$methodNameLower] ?? null;

        if ($declaringId === null) {
            // Real methods win; otherwise honour the root's class-level `@method` tags.
            // Managers forward through `__call` and document the targets this way
            // (instance tags only: the facade's `__callStatic` invokes the root instance).
            $method = $storage->pseudo_methods[$methodNameLower] ?? null;
        } else {
            try {
                $method = $codebase->methods->getStorage($declaringId);
            } catch (\InvalidArgumentException|\UnexpectedValueException) {
                // Declaring method id points at a method storage that is missing (\InvalidArgumentException)
                // or inconsistently indexed (\UnexpectedValueException — Psalm throws this when
                // declaring_method_ids and method storage disagree). Both indicate Psalm's own
                // populator dropped the method; nothing the plugin can do beyond treating the
                // method as unknown and letting @method/native resolution take over.
                return null;
            }

            // Non-public methods are intentionally not surfaced on the facade — mirrors runtime
            // behaviour (only public methods are callable through `__callStatic`) and keeps us
            // out of Psalm's visibility-provider layer.
            if ($method->visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
                return null;
            }
        }

        return $method === null ? null : self::resolveForRoot($codebase, $method, $storage, $methodNameLower);
    }

    /**
     * Resolve `self`, `static` and `parent` of a method (or `@method` tag) forwarded through the root.
     *
     * Psalm commits a provider's answer verbatim, and the raw storage keeps them unresolved
     * on a trait method, so a raw `self` would reach the next call as a class named "self".
     * `self`/`parent` are lexical: the class where the method appears (the trait's importer, or the
     * declaring class of an inherited tag), which may be an ancestor of the root. `static` is the
     * plain root: a facade call proxies to the container-resolved instance.
     */
    private static function resolveForRoot(
        Codebase $codebase,
        MethodStorage $method,
        ClassLikeStorage $root,
        string $methodNameLower,
    ): MethodStorage {
        $lexicalId = $root->appearing_method_ids[$methodNameLower]
            ?? $root->declaring_pseudo_method_ids[$methodNameLower]
            ?? null;
        $self = $lexicalId === null ? $root : $codebase->classlike_storage_provider->get($lexicalId->fq_class_name);
        $static = new TNamedObject($root->name);

        $resolved = MissingMethodCallHandler::resolveStaticInParams($codebase, $method, $self, $static, true);

        // The helper skips a closure param's `$this` type, which Psalm would then bind to the facade.
        $resolved->setParams(\array_map(
            static function (FunctionLikeParameter $param) use ($codebase, $self, $static): FunctionLikeParameter {
                $closureThis = $param->closure_this_type;

                if (!$closureThis instanceof Union) {
                    return $param;
                }

                $param = clone $param;
                $param->closure_this_type = TypeExpander::expandUnion(
                    $codebase,
                    $closureThis,
                    $self->name,
                    $static,
                    $self->parent_class,
                    final: true,
                );

                return $param;
            },
            $resolved->params,
        ));

        return $resolved;
    }
}
