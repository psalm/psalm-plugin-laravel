<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Psalm\Codebase;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelPropertyHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ModelPropertyResolver;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Internal\GenericReceiver;
use Psalm\LaravelPlugin\Internal\LateStatic;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TString;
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
        $groupArg = ArgUtil::byNameOrPosition($args, 0, $method);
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
        if ($method === 'groupby') {
            $codebase = $source->getCodebase();
            $selectors = self::selectorList($arg, $codebase);
            // A subclass without templates (`@extends Collection<int, Rule>`) resolves the stub's `static<K, static<..>>`
            // to itself, so its groups would read as items.
            // @todo-by https://github.com/vimeo/psalm/issues/13988 once `static<...>` is projected through `@extends`, the
            // stub types a single-level groupBy() on a subclass without templates: drop `$templateLess` for that shape
            $storage = ClassLineage::storage($codebase, $class);
            $templateLess = $storage instanceof ClassLikeStorage && ($storage->template_types ?? []) === [];
            // A lone `callable` may be an array callable private to the caller's scope: `useAsCallable()` checks it from
            // the collection's scope and groups by its two elements instead.
            $callable = \array_filter(
                $arg->getAtomicTypes(),
                static fn(Type\Atomic $atomic): bool => $atomic instanceof TCallable,
            );
            if ($selectors !== null || ($templateLess && $callable === [])) {
                return self::nestedGroups($event, $selectors ?? [$arg], $class, $templateLess, $lhs, $args);
            }
        }

        if ($arg->isSingleStringLiteral()) {
            // The result is rebuilt as `<class><key, value>`, which only fits a receiver whose own templates are
            // (TKey, TValue): an intersection or a subclass with a different template list would get a type it does
            // not declare (#1917). A template-bound receiver (`C of Collection<..>`) is judged by its bound.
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

        // Psalm replaces a parameterized `static` in the stub's return type with the receiver template itself, which
        // discards our new arguments. That is only right when the call leaves the shape unchanged (#2005); otherwise
        // (`groupBy()` always nests, `keyBy()` may change the key) keep the rebuilt type so a wrong `@return C` is
        // reported (#2328).
        // @todo-by https://github.com/vimeo/psalm/issues/13997 once Psalm keeps `static<...>` arguments on a template
        // receiver, decline for every template-bound receiver (drop isTemplateBound()/sameShape() and the bound walk
        // in keepsBaseTemplateLayout()) and let the stub's `static<...>` answer.
        if ($method === 'keyby' && self::isTemplateBound($lhs) && self::sameShape($templates, $key, $value)) {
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
     * One level per selector, as Laravel builds them: `newInstance()` (`new static` before 13.x), then
     * `$result->map->groupBy($rest)`. Eloquent's `map()` returns `toBase()` for a collection of non-models, so only
     * its two innermost levels keep the receiver class. A subclass without templates cannot carry the nesting: its
     * levels are the family base class, and only the innermost groups are the subclass.
     *
     * @param non-empty-list<Union> $selectors
     * @param list<\PhpParser\Node\Arg> $args
     */
    private static function nestedGroups(
        MethodReturnTypeProviderEvent $event,
        array $selectors,
        string $class,
        bool $templateLess,
        ?Union $lhs,
        array $args,
    ): ?Union {
        $source = $event->getSource();
        $codebase = $source->getCodebase();
        $depth = \count($selectors);
        $dispatched = ['groupby', 'newinstance', 'useascallable', 'valueretriever'];
        if ($depth > 1) {
            // `$result->map->groupBy($rest)`: the proxy from `__get()`, then `map()`, which on Eloquent calls `toBase()`.
            \array_push($dispatched, '__get', 'map', 'tobase');
        }
        // The levels are built from the dispatched class, so the receiver must name it: `$this` narrowed by
        // `@psalm-if-this-is` inside a subclass dispatches the subclass, a `@mixin` owner the mixin class.
        $named = \array_filter(
            $lhs?->getAtomicTypes() ?? [],
            static fn(Type\Atomic $atomic): bool => $atomic instanceof TNamedObject && \strcasecmp($atomic->value, $class) === 0,
        );
        if ($named === [] || !self::keepsBaseTemplateLayout($lhs, $codebase, $dispatched)) {
            return null;
        }

        $templates = $event->getTemplateTypeParameters();
        if ($templateLess) {
            $key = ClassLineage::projectedTemplate($codebase, new TNamedObject($class), Collection::class, 'TKey');
            $value = ClassLineage::projectedTemplate($codebase, new TNamedObject($class), Collection::class, 'TValue');
        } else {
            $key = $templates[0] ?? null;
            $value = $templates[1] ?? null;
        }

        if (!$key instanceof Union || !$value instanceof Union) {
            return null;
        }

        $model = ModelPropertyResolver::resolveExactlyOneModelClass([$key, $value], 1, $lhs, $codebase);
        $keys = [];
        foreach ($selectors as $selector) {
            $groupKey = self::groupKey($selector, $model, $codebase);
            if (!$groupKey instanceof Union) {
                return null;
            }

            $keys[] = $groupKey;
        }

        $preserveArg = ArgUtil::byNameOrPosition($args, 1, 'preservekeys');
        $preserve = $preserveArg instanceof \PhpParser\Node\Arg ? $source->getNodeTypeProvider()->getType($preserveArg->value) : null;
        $leafKey = !($preserve instanceof Union) || $preserve->isFalse() ? Type::getInt()
            : ($preserve->isTrue() ? $key : Type::combineUnionTypes($key, Type::getInt()));

        $isStatic = !LateStatic::isPlainReceiver($event, $class);
        $eloquent = ClassLineage::isA($codebase, $class, EloquentCollection::class);
        $base = $eloquent ? EloquentCollection::class : Collection::class;
        if (!$templateLess) {
            $leaf = GenericReceiver::rebuild(GenericReceiver::of($event, $class), $class, [$leafKey, $value])
                ->setIsStatic($isStatic, $isStatic);
        } elseif ($codebase->isTypeContainedByType($leafKey, $key)) {
            $leaf = (new TNamedObject($class))->setIsStatic($isStatic, $isStatic);
        } else {
            // Unless `preserveKeys` is `true`, the groups are renumbered, which the subclass's fixed TKey does not admit.
            $leaf = new TGenericObject($base, [$leafKey, $value]);
        }

        $result = new Union([$leaf]);
        $innermost = $depth - 1;
        foreach (\array_reverse($keys, true) as $level => $groupKey) {
            $levelClass = $eloquent && $level < $innermost ? Collection::class : ($templateLess ? $base : $class);
            $static = $isStatic && $levelClass === $class;
            $result = new Union([(new TGenericObject($levelClass, [$groupKey, $result], is_static: $static))->setIsStatic($static, $static)]);
        }

        return $result;
    }

    /**
     * The selectors of a literal list (`['type', fn (Rule $r): int => $r->n]`), or null for any other argument.
     * A list Laravel would call as one callback is not one: `useAsCallable()` sees `[Foo::class, 'k']` as a callable,
     * and as `array_shift()` consumes the list, the same holds for its last two elements (`['n', Foo::class, 'k']`).
     *
     * @return non-empty-list<Union>|null
     * @psalm-mutation-free
     */
    private static function selectorList(Union $arg, Codebase $codebase): ?array
    {
        $list = $arg->isSingleAtomic() ? $arg->getSingleAtomic() : null;
        if (!$list instanceof TKeyedArray || !$list->is_list || $list->fallback_params !== null) {
            return null;
        }

        $selectors = [];
        foreach ($list->properties as $selector) {
            if ($selector->possibly_undefined) {
                return null;
            }

            $selectors[] = $selector;
        }

        $count = \count($selectors);
        if ($count > 1 && self::mayBeCallable($selectors[$count - 2], $selectors[$count - 1], $codebase)) {
            return null;
        }

        return $selectors;
    }

    /**
     * Whether `[$target, $method]` may pass `is_callable()`: the method must be a string (a `callable` value may be
     * one), and the target an object or a class name. A literal is a column unless it names a known class, a
     * namespaced one Psalm did not scan, or a late-static keyword; a closure is callable only with a method of `Closure`.
     *
     * @psalm-mutation-free
     */
    private static function mayBeCallable(Union $target, Union $method, Codebase $codebase): bool
    {
        $names = \array_filter(
            $method->getAtomicTypes(),
            static fn(Type\Atomic $atomic): bool => $atomic instanceof TString || $atomic instanceof TCallable,
        );
        if ($names === []) {
            return false;
        }

        foreach ($target->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TClosure) {
                foreach ($names as $name) {
                    if (!$name instanceof TLiteralString || \str_contains($name->value, '::')
                        || \method_exists(\Closure::class, $name->value) || \strcasecmp($name->value, 'getCurrent') === 0) {
                        return true;
                    }
                }

                continue;
            }

            if (!$atomic instanceof TLiteralString || \str_contains($atomic->value, '\\')
                || \in_array(\strtolower($atomic->value), ['self', 'parent', 'static'], true)
                || ClassLineage::storage($codebase, $atomic->value) instanceof ClassLikeStorage) {
                return true;
            }
        }

        return false;
    }

    /**
     * The key of one selector's level, by the rule `groupBy('column')` uses: `int` when GroupKeyTypeResolver proves
     * the grouped value (a model column, a callback's return) is one, else `array-key`. A string is never a string
     * key, since PHP casts a numeric one to int. Only a `Closure` proves a callback: `useAsCallable()` reads a callable
     * string as a path. Null for a selector that is neither a path nor a callback.
     *
     * @param class-string<\Illuminate\Database\Eloquent\Model>|null $model
     */
    private static function groupKey(Union $selector, ?string $model, Codebase $codebase): ?Union
    {
        if ($selector->isSingleStringLiteral()) {
            $value = $model === null ? null
                : ModelPropertyHandler::resolveColumnType($codebase, $model, $selector->getSingleStringLiteral()->value);
        } else {
            $returns = [];
            foreach ($selector->getAtomicTypes() as $atomic) {
                if ($atomic instanceof TClosure) {
                    $returns[] = $atomic->return_type ?? Type::getMixed();
                } elseif (!$atomic instanceof TString && !$atomic instanceof TCallable) {
                    return null;
                }
            }

            $value = $returns === [] || \count($returns) !== \count($selector->getAtomicTypes()) ? null : Type::combineUnionTypeArray($returns, $codebase);
        }

        return GroupKeyTypeResolver::resolve($value, $codebase) ?? Type::getArrayKey();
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

    /** @psalm-pure */
    private static function isTemplateBound(?Union $lhs): bool
    {
        foreach ($lhs?->getAtomicTypes() ?? [] as $atomic) {
            if ($atomic instanceof TTemplateParam) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Union>|null $templates
     * @psalm-pure
     */
    private static function sameShape(?array $templates, Union $key, Union $value): bool
    {
        return isset($templates[0], $templates[1])
            && $templates[0]->getId() === $key->getId()
            && $templates[1]->getId() === $value->getId();
    }

    /**
     * Every receiver atomic (a template parameter stands for its bound) is a named class without intersections that is
     * a base collection, or a subclass declaring no templates of its own (`@extends Collection<int, Model>`) or exactly
     * `<TKey, TValue>` passed through in order.
     *
     * Known limitation: for any other template list we decline, so Psalm resolves the stub's `static<array-key, TValue>`
     * positionally against the subclass's own templates and the `array-key` can land on a non-key slot; see
     * Issue2005KeyByForeignTemplateListKnownLimitation.phpt.
     *
     * `$dispatched` lists the methods the answered shape runs through at runtime: a subclass must inherit each from
     * Laravel's collections (`newInstance()` exists from 13.x only, so a class without it passes).
     *
     * @param list<lowercase-string> $dispatched
     * @psalm-capabilities read-props
     */
    private static function keepsBaseTemplateLayout(?Union $lhs, Codebase $codebase, array $dispatched = []): bool
    {
        if (!$lhs instanceof Union) {
            return false;
        }

        $pending = \array_values($lhs->getAtomicTypes());
        while ($pending !== []) {
            $atomic = \array_shift($pending);
            if ($atomic instanceof TTemplateParam) {
                \array_push($pending, ...\array_values($atomic->as->getAtomicTypes()));
                continue;
            }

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

            $names = $dispatched;
            if (\in_array('map', $dispatched, true)) {
                // `$result->map` reads a declared `map` property instead of the `__get()` proxy.
                if (isset($storage->declaring_property_ids['map'])) {
                    return false;
                }

                // Eloquent's `map()` picks `toBase()` through `contains()`, and `toBase()` copies the items through `all()`.
                if (ClassLineage::isA($codebase, $atomic->value, EloquentCollection::class)) {
                    \array_push($names, 'contains', 'all');
                }
            }

            foreach ($names as $name) {
                $declaring = $storage->declaring_method_ids[$name] ?? null;
                // A trait alias (`use EnumeratesValues { each as map; }`) runs another Laravel method under this name.
                if ($declaring === null ? $name !== 'newinstance'
                    : $declaring->method_name !== $name || (!self::isBaseCollection($declaring->fq_class_name)
                        && \strcasecmp($declaring->fq_class_name, \Illuminate\Support\Traits\EnumeratesValues::class) !== 0)) {
                    return false;
                }
            }

            $own = \array_keys($storage->template_types ?? []);
            if ($own === []) {
                continue;
            }

            $extended = $storage->template_extended_params[Collection::class] ?? [];
            $passed = [];
            foreach ($extended as $union) {
                $single = $union->isSingle() ? $union->getSingleAtomic() : null;
                $passed[] = $single instanceof TTemplateParam ? $single->param_name : null;
            }

            if (\count($own) !== 2 || $passed !== $own) {
                return false;
            }
        }

        return true;
    }
}
