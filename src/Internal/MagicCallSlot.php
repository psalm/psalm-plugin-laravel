<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Internal;

use Psalm\Codebase;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * Shared gate of the return-type + params provider pairs that serve a name pattern of a Laravel `__call()`
 * (`FactoryRelationMethodProvider`, `RedirectWithMethodProvider`).
 *
 * On the magic path Psalm asks the receiver class's return-type provider before it resolves pseudo-methods and
 * before the seal check, so the provider must decide itself that nothing else owns the name.
 *
 * @internal
 * @psalm-immutable
 */
final class MagicCallSlot
{
    /**
     * No real method (an abstract class's unimplemented interface method included, as Psalm's `methodExists()`
     * resolves it) or pseudo-method (own, trait, ancestor or interface `@method`, boot macro) owns the lowercase
     * `$name`, and the class runs the `__call()` that `$owner` declares.
     *
     * @param class-string $owner
     * @psalm-capabilities read-props
     */
    public static function isFree(Codebase $codebase, ClassLikeStorage $storage, string $name, string $owner): bool
    {
        if (isset($storage->declaring_method_ids[$name])
            || ($storage->abstract && isset($storage->overridden_method_ids[$name]))
            || isset($storage->pseudo_methods[$name])
        ) {
            return false;
        }

        $laravel = $codebase->classlike_storage_provider->get($owner)->declaring_method_ids['__call'] ?? null;
        $declaring = $storage->declaring_method_ids['__call'] ?? null;

        return $laravel !== null
            && $declaring !== null
            && (string) $declaring === (string) $laravel
            && !self::interfaceDeclares($codebase, $storage, $name);
    }

    /**
     * A real method or a pseudo-method (own, trait, ancestor or interface `@method`, boot macro) of the class owns the
     * lowercase `$name`, an abstract class's unimplemented interface method included.
     *
     * @psalm-capabilities read-props
     */
    public static function owns(Codebase $codebase, ClassLikeStorage $storage, string $name): bool
    {
        return isset($storage->declaring_method_ids[$name])
            || ($storage->abstract && isset($storage->overridden_method_ids[$name]))
            || isset($storage->pseudo_methods[$name])
            || self::interfaceDeclares($codebase, $storage, $name);
    }

    /**
     * The storage of a class-like named in a type or an ancestry map, through its `class_alias()` target, or null
     * when Psalm has none ("not proven").
     *
     * @psalm-capabilities read-props
     */
    public static function storage(Codebase $codebase, string $name): ?ClassLikeStorage
    {
        try {
            return $codebase->classlike_storage_provider->get($codebase->classlikes->getUnAliasedName($name));
        } catch (\InvalidArgumentException|UnpopulatedClasslikeException) {
            return null;
        }
    }

    /**
     * Every receiver atomic of the called class (Psalm asks once per union member and combines the answers).
     *
     * @return list<Atomic>
     * @psalm-pure
     */
    public static function receivers(?Union $type, string $class): array
    {
        $matches = [];
        foreach ($type?->getAtomicTypes() ?? [] as $atomic) {
            $named = self::named($atomic);
            if ($named instanceof TNamedObject && \strcasecmp($named->value, $class) === 0) {
                $matches[] = $atomic;
            }
        }

        return $matches;
    }

    /**
     * The object type of an atomic, a template through its single-atomic bound.
     *
     * @psalm-pure
     */
    public static function named(Atomic $atomic): ?TNamedObject
    {
        $atomic = $atomic instanceof TTemplateParam && $atomic->as->isSingleAtomic() ? $atomic->as->getSingleAtomic() : $atomic;

        return $atomic instanceof TNamedObject ? $atomic : null;
    }

    /**
     * Psalm's own pseudo-method lookup (`MissingMethodCallHandler::findPseudoMethodAndClassStorages()`) also walks
     * the implemented interfaces, resolving an aliased one.
     *
     * @psalm-capabilities read-props
     */
    private static function interfaceDeclares(Codebase $codebase, ClassLikeStorage $storage, string $name): bool
    {
        foreach ($storage->class_implements as $interface => $_) {
            if (isset(self::storage($codebase, $interface)->pseudo_methods[$name])) {
                return true;
            }
        }

        return false;
    }
}
