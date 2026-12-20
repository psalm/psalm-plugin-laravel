<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Http;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Atomic\TTemplateParamClass;
use Psalm\Type\Union;

/**
 * `UserResource::collection($users)` is `AnonymousResourceCollection<UserResource>`: Laravel's `collection()` returns
 * `static::newCollection()`, which wraps `static::class`.
 *
 * Not a `@return AnonymousResourceCollection<static>` stub: re-declaring `JsonResource` makes it non-user-defined, and
 * Psalm then skips the inheritance checks of all its subclasses. The provider is registered on `JsonResource` and
 * every descendant, since `parent::collection()` from a direct subclass only asks the caller's class. The resource is
 * the receiver as Psalm types it: `static`, `self`, `parent` forward the late static class, an expression receiver
 * keeps its type arguments and templates. A first-class callable gets no provider call, so its closure is retyped
 * after analysis. Everything declines to Laravel's own type unless both `collection()` and the late static class's
 * `newCollection()` are Laravel's. Rationale and known gaps: decisions.md.
 *
 * @internal
 */
final class JsonResourceCollectionHandler implements AfterCodebasePopulatedInterface, AfterExpressionAnalysisInterface
{
    private const COLLECTION_ID = 'illuminate\http\resources\json\jsonresource::collection';

    private const LARAVEL = 0;

    private const OWN_COLLECTION = 1;

    private const OWN_NEW_COLLECTION = 2;

    /** Laravel's own `newCollection()` bodies: each builds an `AnonymousResourceCollection` of `static::class`. */
    private const LARAVEL_NEW_COLLECTION = [
        'illuminate\http\resources\json\jsonresource',
        'illuminate\http\resources\jsonapi\jsonapiresource',
    ];

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $baseLc = \strtolower(JsonResource::class);
        foreach ($codebase->classlike_storage_provider::getAll() as $lc => $storage) {
            if ($lc === $baseLc || isset($storage->parent_classes[$baseLc])) {
                $codebase->methods->return_type_provider->registerClosure($storage->name, self::getMethodReturnType(...));
            }
        }
    }

    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        // Fires for every method called on a resource.
        if ($event->getMethodNameLowercase() !== 'collection') {
            return null;
        }

        $called = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $resources = self::resources($event->getSource(), $event->getContext(), $event->getStmt(), $called);

        return $resources === null ? null : self::collectionOf($resources);
    }

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        // PHP rejects a nullsafe first-class callable, so these two are the only shapes.
        if (
            !$expr instanceof StaticCall && !$expr instanceof MethodCall
            || !$expr->name instanceof Identifier
            || \strtolower($expr->name->name) !== 'collection'
            || !$expr->isFirstClassCallable()
        ) {
            return null;
        }

        $source = $event->getStatementsSource();
        $type = $source->getNodeTypeProvider()->getType($expr);
        if (!$type instanceof Union) {
            return null;
        }

        $resources = self::resources($source, $event->getContext(), $expr, null);
        if ($resources === null) {
            return null;
        }

        // Only the closures of Laravel's collection(); an override has its own callable id and keeps its type.
        $answer = self::collectionOf($resources);
        $atomics = [];
        $changed = false;
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TClosure && $atomic->callable_id === self::COLLECTION_ID) {
                $atomic = $atomic->replace($atomic->params, $answer);
                $changed = true;
            }

            $atomics[] = $atomic;
        }

        if ($changed) {
            $source->getNodeTypeProvider()->setType($expr, $type->setTypes($atomics));
        }

        return null;
    }

    /**
     * The resource types `collection()` wraps, or null to keep Laravel's type. `$called` is the class Psalm asks
     * about; null (a first-class callable) takes every receiver atomic.
     *
     * @return non-empty-list<Atomic>|null
     */
    private static function resources(
        StatementsSource $source,
        Context $context,
        StaticCall|MethodCall $stmt,
        ?string $called,
    ): ?array {
        $codebase = $source->getCodebase();

        if ($stmt instanceof StaticCall && $stmt->class instanceof Name) {
            $name = \strtolower($stmt->class->toString());
            if (\in_array($name, ['self', 'static', 'parent'], true)) {
                $selfClass = $context->self;
                $lookup = $name === 'parent' ? $source->getParentFQCLN() : $selfClass;
                if (
                    $selfClass === null
                    || $lookup === null
                    || self::dispatch($codebase, $lookup, $selfClass) !== self::LARAVEL
                ) {
                    return null;
                }

                return [self::lateStatic($codebase, $selfClass)];
            }

            $class = $called ?? ClassLikeAnalyzer::getFQCLNFromNameObject($stmt->class, $source->getAliases());

            return self::dispatch($codebase, $class, $class) === self::LARAVEL
                ? [new TNamedObject($codebase->classlike_storage_provider->get($class)->name)]
                : null;
        }

        $receiver = $stmt instanceof StaticCall ? $stmt->class : $stmt->var;
        $receiverType = $source->getNodeTypeProvider()->getType($receiver);
        $calledLc = $called === null ? null : \strtolower($codebase->classlikes->getUnAliasedName($called));

        $resources = [];
        foreach ($receiverType?->getAtomicTypes() ?? [] as $atomic) {
            foreach (self::receiverResources($atomic) as [$class, $resource]) {
                if ($calledLc !== null && \strtolower($codebase->classlikes->getUnAliasedName($class)) !== $calledLc) {
                    continue;
                }

                $dispatch = self::dispatch($codebase, $class, $class);
                if ($dispatch === self::LARAVEL) {
                    $resources[] = $resource;
                } elseif ($called !== null || $dispatch === self::OWN_NEW_COLLECTION) {
                    // A first-class callable shares one closure among every receiver that inherits Laravel's
                    // collection(); one of them building its own collection leaves that closure as it is.
                    return null;
                }
            }
        }

        if ($resources !== []) {
            return $resources;
        }

        // The receiver names the class only through an intersection or a type Psalm resolved itself.
        return $called !== null && self::dispatch($codebase, $called, $called) === self::LARAVEL
            ? [new TNamedObject($codebase->classlike_storage_provider->get($called)->name)]
            : null;
    }

    /**
     * The class each receiver atomic dispatches on, with the resource type it stands for.
     *
     * @return list<array{string, Atomic}>
     * @psalm-pure
     */
    private static function receiverResources(Atomic $atomic): array
    {
        if ($atomic instanceof TTemplateParamClass) {
            return [[$atomic->as, new TTemplateParam(
                $atomic->param_name,
                new Union([$atomic->as_type ?? new TNamedObject($atomic->as)]),
                $atomic->defining_class,
            )]];
        }

        if ($atomic instanceof TLiteralClassString) {
            return [[$atomic->value, new TNamedObject($atomic->value)]];
        }

        if ($atomic instanceof TClassString) {
            return $atomic->as === 'object' ? [] : [[$atomic->as, $atomic->as_type ?? new TNamedObject($atomic->as)]];
        }

        if ($atomic instanceof TTemplateParam) {
            $pairs = [];
            foreach ($atomic->as->getAtomicTypes() as $bound) {
                if ($bound instanceof TNamedObject) {
                    $pairs[] = [$bound->value, $atomic];
                }
            }

            return $pairs;
        }

        if ($atomic instanceof TNamedObject && !$atomic instanceof TClosure) {
            return [[$atomic->value, $atomic]];
        }

        return [];
    }

    /**
     * Whether `$lookup::collection()` is Laravel's and `$static::newCollection()`, the late static class's, is
     * Laravel's too.
     *
     * @return self::LARAVEL|self::OWN_COLLECTION|self::OWN_NEW_COLLECTION
     * @psalm-capabilities read-props
     */
    private static function dispatch(Codebase $codebase, string $lookup, string $static): int
    {
        if (!$codebase->classlike_storage_provider->has($lookup) || !$codebase->classlike_storage_provider->has($static)) {
            return self::OWN_COLLECTION;
        }

        $collection = $codebase->methods->getDeclaringMethodId(new MethodIdentifier($lookup, 'collection'));
        if (!$collection instanceof \Psalm\Internal\MethodIdentifier || \strtolower((string) $collection) !== self::COLLECTION_ID) {
            return self::OWN_COLLECTION;
        }

        $newCollection = $codebase->methods->getDeclaringMethodId(new MethodIdentifier($static, 'newcollection'));

        return $newCollection instanceof \Psalm\Internal\MethodIdentifier
            && \in_array(\strtolower($newCollection->fq_class_name), self::LARAVEL_NEW_COLLECTION, true)
            ? self::LARAVEL
            : self::OWN_NEW_COLLECTION;
    }

    /**
     * The late static class as Psalm types `$this` in it: a generic class keeps its own templates.
     *
     * @psalm-capabilities read-props
     */
    private static function lateStatic(Codebase $codebase, string $selfClass): TNamedObject
    {
        $storage = $codebase->classlike_storage_provider->get($selfClass);
        if ($storage->template_types === null || $storage->template_types === []) {
            return new TNamedObject($storage->name, !$storage->final);
        }

        $params = [];
        foreach ($storage->template_types as $name => $bounds) {
            $params[] = new Union([new TTemplateParam($name, \reset($bounds), \array_key_first($bounds))]);
        }

        return new TGenericObject($storage->name, $params, false, !$storage->final);
    }

    /**
     * @param non-empty-list<Atomic> $resources
     * @psalm-pure
     */
    private static function collectionOf(array $resources): Union
    {
        $collections = [];
        foreach ($resources as $resource) {
            $collections[] = new TGenericObject(AnonymousResourceCollection::class, [new Union([$resource])]);
        }

        return new Union($collections);
    }
}
