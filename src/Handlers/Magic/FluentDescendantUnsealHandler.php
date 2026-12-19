<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Magic;

use Illuminate\Support\Fluent;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;

/**
 * Lifts the `sealAllMethods` default from untagged `Fluent` descendants (vendor packages included) that carry no seal
 * of their own and still run `Fluent::__call()`, which accepts any name: `$plain->anything(1)` is then typed through
 * that `__call` like on the stubbed base class. A `@method` tag or `@psalm-seal-methods` (`sealed_methods === true`),
 * an inherited seal, or a `__call` of the subclass's own keeps the class sealed. Only the method seal is lifted: such
 * a class keeps the config's property seal, and its static calls of undeclared names are no longer reported (Psalm
 * keeps one seal flag for `__call` and `__callStatic`).
 *
 * Written after population, never on `Fluent` itself: the Populator copies a non-null parent seal onto every child
 * (stubs/common/Support/Fluent.phpstub). Language server: the hook does not run again after a file reload, so a
 * rescanned untagged subclass is reported until restart, and a rescanned tagged child of an unsealed untagged
 * parent inherits `false` until restart.
 *
 * @internal
 */
final class FluentDescendantUnsealHandler implements AfterCodebasePopulatedInterface
{
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $provider = $event->getCodebase()->classlike_storage_provider;
        if (!$provider->has(Fluent::class)) {
            return;
        }

        $call = $provider->get(Fluent::class)->declaring_method_ids['__call'] ?? null;
        if ($call === null) {
            return;
        }

        $fluentLc = \strtolower(Fluent::class);
        foreach ($provider::getAll() as $storage) {
            if ($storage->sealed_methods === null
                && isset($storage->parent_classes[$fluentLc])
                && (string) ($storage->declaring_method_ids['__call'] ?? '') === (string) $call
            ) {
                $storage->sealed_methods = false;
            }
        }
    }
}
