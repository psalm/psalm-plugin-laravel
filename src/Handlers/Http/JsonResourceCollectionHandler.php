<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Http;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\Node\VirtualNode;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * `UserResource::collection($users)` is `AnonymousResourceCollection<UserResource>`: Laravel's `collection()` returns
 * `static::newCollection()`, which wraps `static::class`.
 *
 * Only a static call that names its class is answered: `UserResource::collection()` (the late static class is that
 * class), and `static::`, `self::`, `parent::` (which forward the caller's late static class, `C&static` in a
 * non-final class). Any other form keeps Laravel's declared type: an instance or other expression operand, a dynamic
 * method name, a first-class callable. So does a call whose `collection()` or whose late static class's
 * `newCollection()` is not Laravel's. Not a `JsonResource` stub, which would disable Psalm's inheritance checks on
 * every resource subclass.
 *
 * Do not extend it to instance, class-string or first-class-callable receivers: each was probed and can name a class
 * the runtime does not use (a template bound by several classes, `class-string<T>` narrowed by `is_a()`).
 * Known gaps: JsonResourceCollectionKnownLimitation.phpt.
 *
 * @internal
 */
final class JsonResourceCollectionHandler implements AfterCodebasePopulatedInterface
{
    private const COLLECTION_ID = 'illuminate\http\resources\json\jsonresource::collection';

    /** Laravel's own `newCollection()` bodies: each builds an `AnonymousResourceCollection` of `static::class`. */
    private const LARAVEL_NEW_COLLECTION = [
        'illuminate\http\resources\json\jsonresource',
        'illuminate\http\resources\jsonapi\jsonapiresource',
    ];

    /**
     * Psalm asks the declaring class (`JsonResource`) for an inherited `collection()`, except for `parent::collection()`
     * from a direct subclass: the called method is `JsonResource`'s own there, and Psalm asks only the caller's class.
     */
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $baseLc = \strtolower(JsonResource::class);
        foreach ($codebase->classlike_storage_provider::getAll() as $lc => $storage) {
            if ($lc === $baseLc || \strtolower((string) $storage->parent_class) === $baseLc) {
                $codebase->methods->return_type_provider->registerClosure($storage->name, self::getMethodReturnType(...));
            }
        }
    }

    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        // Fires for every method called on these classes.
        if ($event->getMethodNameLowercase() !== 'collection') {
            return null;
        }

        // Psalm hands a dynamic name of a literal value (`A::{$name}()`) over as a virtual identifier, and builds
        // virtual calls for string callables.
        $stmt = $event->getStmt();
        if (
            !$stmt instanceof StaticCall
            || $stmt instanceof VirtualNode
            || !$stmt->class instanceof Name
            || !$stmt->name instanceof Identifier
            || $stmt->name instanceof VirtualNode
            || \strtolower($stmt->name->name) !== 'collection'
            || $stmt->isFirstClassCallable()
        ) {
            return null;
        }

        $source = $event->getSource();
        $codebase = $source->getCodebase();
        // The class Psalm dispatches on; when it asks the declaring class instead, this is the called class.
        $called = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $keyword = $stmt->class->toLowerString();
        $resource = \in_array($keyword, ['static', 'self', 'parent'], true)
            ? self::lateStaticResource($codebase, $source, $event->getContext(), $keyword, $called)
            : self::namedResource($codebase, $source, $stmt->class, $called);

        return $resource instanceof \Psalm\Type\Atomic\TNamedObject
            ? new Union([new TGenericObject(AnonymousResourceCollection::class, [new Union([$resource])])])
            : null;
    }

    /**
     * `UserResource::collection()`: the late static class is the named class. Psalm dispatches a named trait the
     * class uses on `self`, so the name must agree with the class Psalm asks about.
     *
     * @psalm-impure
     * @todo-by >v7.50.0 replace `@psalm-impure` with `@psalm-capabilities read-props` (https://github.com/vimeo/psalm/pull/18331)
     */
    private static function namedResource(Codebase $codebase, StatementsSource $source, Name $name, string $called): ?TNamedObject
    {
        $named = ClassLikeAnalyzer::getFQCLNFromNameObject($name, $source->getAliases());

        return self::sameClass($codebase, $named, $called) && self::isLaravelDispatch($codebase, $called, $called)
            ? new TNamedObject($codebase->classlike_storage_provider->get($called)->name)
            : null;
    }

    /**
     * `static::`, `self::` and `parent::` forward the late static class, which is `self` only while Psalm has not
     * narrowed `$this` to a subclass (`$this instanceof Child`, which Psalm also dispatches `static::` on). In a
     * non-final class, `static` may still be a subclass this check never sees
     * (JsonResourceCollectionKnownLimitation.phpt).
     */
    private static function lateStaticResource(
        Codebase $codebase,
        StatementsSource $source,
        Context $context,
        string $keyword,
        string $called,
    ): ?TNamedObject {
        $self = $context->self;
        $lookup = $keyword === 'parent' ? $source->getParentFQCLN() : $self;
        if (
            $self === null
            || $lookup === null
            || !self::sameClass($codebase, $called, $self)
            || !self::isUnnarrowedThis($codebase, $context, $self)
            || !self::isLaravelDispatch($codebase, $lookup, $self)
        ) {
            return null;
        }

        $storage = $codebase->classlike_storage_provider->get($self);

        return new TNamedObject($storage->name, !$storage->final);
    }

    /** @psalm-capabilities read-props */
    private static function isUnnarrowedThis(Codebase $codebase, Context $context, string $self): bool
    {
        $thisType = $context->vars_in_scope['$this'] ?? null;
        if ($thisType === null) {
            return true;
        }

        $atomic = $thisType->isSingleAtomic() ? $thisType->getSingleAtomic() : null;

        return $atomic instanceof TNamedObject
            && $atomic->extra_types === []
            && self::sameClass($codebase, $atomic->value, $self);
    }

    /** @psalm-capabilities read-props */
    private static function sameClass(Codebase $codebase, string $a, string $b): bool
    {
        return \strtolower($codebase->classlikes->getUnAliasedName($a))
            === \strtolower($codebase->classlikes->getUnAliasedName($b));
    }

    /**
     * Whether `$lookup::collection()` is Laravel's, and so is the `newCollection()` of the late static class.
     *
     * @psalm-capabilities read-props
     */
    private static function isLaravelDispatch(Codebase $codebase, string $lookup, string $static): bool
    {
        $storage = $codebase->classlike_storage_provider;
        if (!$storage->has($lookup) || !$storage->has($static)) {
            return false;
        }

        $collection = $codebase->methods->getDeclaringMethodId(new MethodIdentifier($lookup, 'collection'));
        $newCollection = $codebase->methods->getDeclaringMethodId(new MethodIdentifier($static, 'newcollection'));

        return $collection instanceof \Psalm\Internal\MethodIdentifier
            && \strtolower((string) $collection) === self::COLLECTION_ID
            && $newCollection instanceof \Psalm\Internal\MethodIdentifier
            && \in_array(\strtolower($newCollection->fq_class_name), self::LARAVEL_NEW_COLLECTION, true);
    }
}
