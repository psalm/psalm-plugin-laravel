<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Http;

use Illuminate\Http\RedirectResponse;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Psalm\Codebase;
use Psalm\LaravelPlugin\Internal\MagicCallSlot;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\MethodParamsProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Type;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TObjectWithProperties;
use Psalm\Type\Union;

/**
 * `with{Key}($value)` served by Laravel's `RedirectResponse::__call()`, which flashes
 * `with(Str::snake(substr($method, 4)), $parameters[0])` and returns `$this` for a name starting with (case-sensitive)
 * `with`, and throws for any other name.
 *
 * Laravel's `__call` says `@return mixed`, and no stub can test the spelled name: Psalm hands `__call` the lowercased
 * name, so `WithFoo` would pass too. Hence a return-type + params pair, the shape of FactoryRelationMethodProvider,
 * registered on `RedirectResponse` and every descendant (providers dispatch on the receiver's exact class). A call is
 * claimed only when {@see MagicCallSlot::isFree()} holds and no `@mixin` is in reach (Psalm resolves mixin members
 * before the magic path); the answer is the receiver itself, an intersection only when no other part owns the name.
 *
 * Not a `MethodExistenceProvider` (it gets the lowercased name and no call node) nor injected pseudo-methods (the names
 * are open-ended, and the keys are lowercase).
 *
 * Known gaps: RedirectResponseDynamicWithKnownLimitation.phpt. Also not seen: a subclass that overrides `with()`, and
 * a descendant's own `with*` method or `__call` behind a parent-typed receiver.
 *
 * @internal
 */
final class RedirectWithMethodProvider implements AfterCodebasePopulatedInterface
{
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $baseLc = \strtolower(RedirectResponse::class);
        foreach ($codebase->classlike_storage_provider::getAll() as $lc => $storage) {
            if ($lc === $baseLc || isset($storage->parent_classes[$baseLc])) {
                $codebase->methods->return_type_provider->registerClosure($storage->name, self::getMethodReturnType(...));
                $codebase->methods->params_provider->registerClosure($storage->name, self::getMethodParams(...));
            }
        }
    }

    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $stmt = $event->getStmt();
        if (!$stmt instanceof MethodCall || !$stmt->name instanceof Identifier || !self::isWithName($stmt->name->name)) {
            return null;
        }

        $class = $event->getFqClasslikeName();
        $name = $event->getMethodNameLowercase();
        $source = $event->getSource();
        $codebase = $source->getCodebase();
        if (!self::isWithSlot($codebase, $codebase->classlike_storage_provider->get($class), $name)) {
            return null;
        }

        $receivers = self::receivers($codebase, $source->getNodeTypeProvider()->getType($stmt->var), $class, $name);

        return $receivers === [] ? null : new Union($receivers);
    }

    /**
     * Laravel reads `$parameters[0]` unconditionally and ignores the rest, so one required `mixed $value`. Psalm
     * checks an unpacked argument against every remaining parameter, so any unpack takes `mixed ...$parameters`.
     *
     * @return list<FunctionLikeParameter>|null
     */
    public static function getMethodParams(MethodParamsProviderEvent $event): ?array
    {
        $name = $event->getMethodNameLowercase();
        $codebase = $event->getStatementsSource()?->getCodebase();
        if (!self::isWithName($name)
            || !$codebase instanceof Codebase
            || !self::isWithSlot($codebase, $codebase->classlike_storage_provider->get($event->getFqClasslikeName()), $name)
        ) {
            return null;
        }

        if (\in_array(true, \array_column($event->getCallArgs() ?? [], 'unpack'), true)) {
            return [new FunctionLikeParameter('parameters', false, Type::getMixed(), null, is_optional: true, is_variadic: true)];
        }

        return [new FunctionLikeParameter('value', false, Type::getMixed(), null, is_optional: false)];
    }

    /** @psalm-capabilities read-props */
    private static function isWithSlot(Codebase $codebase, ClassLikeStorage $storage, string $name): bool
    {
        return MagicCallSlot::isFree($codebase, $storage, $name, RedirectResponse::class)
            && !self::reachesMixin($codebase, $storage);
    }

    /**
     * The class, a trait it uses (traits of traits included) or an ancestor or its traits declares a `@mixin`: the
     * scopes Psalm searches for a mixin member. Blanket, since `RedirectResponse` itself has none.
     *
     * @psalm-capabilities read-props
     */
    private static function reachesMixin(Codebase $codebase, ClassLikeStorage $storage): bool
    {
        $queue = [$storage];
        foreach ($storage->parent_classes as $parent => $_) {
            $queue[] = MagicCallSlot::storage($codebase, $parent);
        }

        $seen = [];
        while ($queue !== []) {
            $scope = \array_pop($queue);
            if ($scope === null || isset($seen[$scope->name])) {
                continue;
            }

            $seen[$scope->name] = true;
            if ($scope->namedMixins !== [] || $scope->templatedMixins !== []) {
                return true;
            }

            foreach ($scope->used_traits as $trait => $_) {
                $queue[] = MagicCallSlot::storage($codebase, $trait);
            }
        }

        return false;
    }

    /**
     * Every receiver atomic with the called class as its head or as an intersection part. Psalm intersects the
     * answers of every part, so an intersection is claimed only when each other part is an object shape without that
     * method, or a class-like whose storage proves it neither owns the name nor reaches a `@mixin`; otherwise its own
     * method would collide with this answer.
     *
     * @return list<Atomic>
     * @psalm-capabilities read-props
     */
    private static function receivers(Codebase $codebase, ?Union $type, string $class, string $name): array
    {
        $matches = [];
        foreach ($type?->getAtomicTypes() ?? [] as $atomic) {
            $named = MagicCallSlot::named($atomic);
            if (!$named instanceof TNamedObject) {
                continue;
            }

            $found = false;
            foreach ([$named, ...\array_values($named->extra_types)] as $part) {
                if (!$found && $part instanceof TNamedObject && \strcasecmp($part->value, $class) === 0) {
                    $found = true;
                    continue;
                }

                if ($part instanceof TObjectWithProperties) {
                    if (isset($part->methods[$name])) {
                        continue 2;
                    }

                    continue;
                }

                $storage = $part instanceof TNamedObject ? MagicCallSlot::storage($codebase, $part->value) : null;
                if (!$storage instanceof ClassLikeStorage
                    || MagicCallSlot::owns($codebase, $storage, $name)
                    || self::reachesMixin($codebase, $storage)
                ) {
                    continue 2;
                }
            }

            if ($found) {
                $matches[] = $atomic;
            }
        }

        return $matches;
    }

    /**
     * Laravel's prefix test is case-sensitive on the spelled name: `WithFoo()` throws. The params provider gets only
     * the lowercased name, but on the magic path Psalm asks it only once the return-type provider has answered.
     *
     * @psalm-pure
     */
    private static function isWithName(string $name): bool
    {
        return \strlen($name) > 4 && \str_starts_with($name, 'with');
    }
}
