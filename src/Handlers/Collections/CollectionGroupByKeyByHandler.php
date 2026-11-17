<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelPropertyHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ModelPropertyResolver;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\GenericReceiver;
use Psalm\LaravelPlugin\Internal\LateStatic;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

final class CollectionGroupByKeyByHandler implements MethodReturnTypeProviderInterface
{
    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [Collection::class, EloquentCollection::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();
        $args = $event->getCallArgs();
        if (!\in_array($method, ['groupby', 'keyby'], true) || $args === []
            || ($method === 'keyby' && \count($args) !== 1) || \count($args) > 2 || ArgUtil::hasUnpack($args)) {
            return null;
        }

        $source = $event->getSource();
        // `groupBy($groupBy, $preserveKeys = false)` / `keyBy($keyBy)`: a named call can reorder them.
        $groupArg = ArgUtil::byNameOrPosition($args, 0, $method === 'keyby' ? 'keyby' : 'groupby');
        if (!$groupArg instanceof \PhpParser\Node\Arg) {
            return null;
        }

        $arg = $source->getNodeTypeProvider()->getType($groupArg->value);
        if (!$arg instanceof Union) {
            return null;
        }

        $class = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $templates = $event->getTemplateTypeParameters();
        $stmt = $event->getStmt();
        $lhs = $stmt instanceof \PhpParser\Node\Expr\MethodCall
            ? $source->getNodeTypeProvider()->getType($stmt->var)
            : null;
        if ($arg->isSingleStringLiteral()) {
            // The result is rebuilt as `<class><key, value>`, which only fits a receiver whose own templates are
            // (TKey, TValue): an intersection or a subclass with a different template list would get a type it does
            // not declare (#1917). A template-bound receiver (`C of Collection<..>`) is left to the stub's `static<...>`.
            if (!self::keepsBaseTemplateLayout($lhs, $source->getCodebase())) {
                return null;
            }

            $model = ModelPropertyResolver::resolveExactlyOneModelClass($templates, 1, $lhs, $source->getCodebase());
            $key = $model === null ? null : GroupKeyTypeResolver::resolve(
                ModelPropertyHandler::resolveColumnType($source->getCodebase(), $model, $arg->getSingleStringLiteral()->value),
                $source->getCodebase(),
            );
            $value = $templates[1] ?? ($model === null ? null : new Union([new TNamedObject($model)]));
        } elseif (self::returnsMixed($arg) && self::isBaseCollection($class) && self::isExactBaseCollection($lhs)) {
            // Laravel casts group/key values to array keys at runtime, but Psalm carries `mixed` through the stub's
            // TGroupKey/TNewKey conditional, so the outer key would be `array-key|mixed` and break `static<TKey, ...>` calls.
            // Both the dispatched class and the receiver expression must be exactly a base collection: subclasses may
            // reorder templates (`$this` inside one can still be typed as the base), and template or intersection
            // receivers make the answer disagree with what Psalm merges for the other members.
            $key = Type::getArrayKey();
            $value = $templates[1] ?? null;
        } else {
            return null;
        }

        if (!$key instanceof Union || !$value instanceof Union) {
            return null;
        }

        $isStatic = !LateStatic::isPlainReceiver($event, $class);
        $receiver = GenericReceiver::of($event, $class);

        if ($method === 'keyby') {
            return new Union([GenericReceiver::rebuild($receiver, $class, [$key, $value])->setIsStatic($isStatic, $isStatic)]);
        }

        $innerKey = $templates[0] ?? null;
        $preserveArg = ArgUtil::byNameOrPosition($args, 1, 'preservekeys');
        $preserve = $preserveArg instanceof \PhpParser\Node\Arg ? $source->getNodeTypeProvider()->getType($preserveArg->value) : null;
        if (!$innerKey instanceof Union) {
            return null;
        }

        $innerKey = !($preserve instanceof Union) || $preserve->isFalse() ? Type::getInt()
            : ($preserve->isTrue() ? $innerKey : Type::combineUnionTypes($innerKey, Type::getInt()));

        // Laravel builds the inner groups with `new static` as well, so they follow the outer flag.
        return new Union([(new TGenericObject($class, [$key,
            new Union([GenericReceiver::rebuild($receiver, $class, [$innerKey, $value])->setIsStatic($isStatic, $isStatic)]),
        ], is_static: $isStatic))->setIsStatic($isStatic, $isStatic)]);
    }

    /**
     * @psalm-pure
     */
    private static function returnsMixed(Union $arg): bool
    {
        $mixed = false;
        foreach ($arg->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TClosure && !$atomic instanceof TCallable) {
                return false;
            }

            $mixed = $mixed || $atomic->return_type?->hasMixed() === true;
        }

        return $mixed;
    }

    /** @psalm-pure */
    private static function isBaseCollection(string $class): bool
    {
        return \in_array(\strtolower($class), ['illuminate\support\collection', 'illuminate\database\eloquent\collection'], true);
    }

    /**
     * @psalm-pure
     */
    private static function isExactBaseCollection(?Union $lhs): bool
    {
        if (!$lhs instanceof Union) {
            return false;
        }

        foreach ($lhs->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject || $atomic->extra_types !== [] || !self::isBaseCollection($atomic->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every receiver atomic is a named class without intersections that is a base collection, or a subclass declaring
     * no templates of its own (`@extends Collection<int, Model>`) or exactly `<TKey, TValue>` passed through in order.
     * A template-bound receiver declines: Psalm (7.18+, vimeo/psalm#14579) keeps the stub's `static<...>` arguments
     * on it, so the stub already answers.
     *
     * Known limitation: for any other template list we decline, so Psalm resolves the stub's `static<array-key, TValue>`
     * positionally against the subclass's own templates and the `array-key` can land on a non-key slot; see
     * Issue2005KeyByForeignTemplateListKnownLimitation.phpt.
     *
     * @psalm-capabilities read-props
     */
    private static function keepsBaseTemplateLayout(?Union $lhs, \Psalm\Codebase $codebase): bool
    {
        if (!$lhs instanceof Union) {
            return false;
        }

        foreach ($lhs->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject || $atomic->extra_types !== []) {
                return false;
            }

            if (self::isBaseCollection($atomic->value)) {
                continue;
            }

            try {
                $storage = $codebase->classlike_storage_provider->get($atomic->value);
            } catch (\InvalidArgumentException|UnpopulatedClasslikeException) {
                return false;
            }

            $own = \array_keys($storage->template_types ?? []);
            if ($own === []) {
                continue;
            }

            $extended = $storage->template_extended_params[Collection::class] ?? [];
            $passed = [];
            foreach ($extended as $union) {
                $single = $union->isSingleAtomic() ? $union->getSingleAtomic() : null;
                $passed[] = $single instanceof TTemplateParam ? $single->param_name : null;
            }

            if (\count($own) !== 2 || $passed !== $own) {
                return false;
            }
        }

        return true;
    }
}
