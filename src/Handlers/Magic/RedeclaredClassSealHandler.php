<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Magic;

use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;

/**
 * Restores the `sealAllMethods` / `sealAllProperties` defaults on vendor classes the plugin re-declares in a stub.
 *
 * Psalm applies both only to user-defined classes (`ClassLikeStorage::hasSealedMethods()` / `hasSealedProperties()`),
 * and a stub re-declaration marks the class non-user-defined, so a `__call` / `__get` that throws for an unknown
 * name (`Macroable::__call()` without a macro, or a forward to a stub `@mixin` target that lacks the member)
 * silently accepts any name. A `@psalm-seal-methods` / `@psalm-seal-properties` tag in the stub would seal it
 * even where the project disabled the default and propagate the explicit seal to user subclasses, so the config
 * value is copied instead. An explicit seal tag on the stub (`sealed_* !== null`) wins. Registered macros stay
 * callable: MacroHandler declares them as pseudo-methods, which Psalm consults before reporting on a sealed
 * class, and a sealed class still resolves its `@mixin` members.
 */
final class RedeclaredClassSealHandler implements AfterCodebasePopulatedInterface
{
    /** Only classes whose `__call` throws for an unknown name, or that the config sealed before a stub re-declared them. */
    private const METHOD_SEALED_CLASSES = [
        'Illuminate\Http\RedirectResponse',
        'Illuminate\Http\Resources\Json\AnonymousResourceCollection',
        'Illuminate\Http\Resources\Json\JsonResource',
        'Illuminate\Process\Factory',
        'Illuminate\Testing\TestComponent',
        'Laravel\Ai\Tools\Request',
    ];

    /** Only classes whose `__get` fails for an unknown name, or that the config sealed before a stub re-declared them. */
    private const PROPERTY_SEALED_CLASSES = [
        'Illuminate\Http\Resources\Json\AnonymousResourceCollection',
        'Illuminate\Http\Resources\Json\JsonResource',
        'Illuminate\Testing\TestComponent',
    ];

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $provider = $codebase->classlike_storage_provider;
        $config = $codebase->config;

        foreach (self::METHOD_SEALED_CLASSES as $fqcn) {
            if ($provider->has($fqcn)) {
                $provider->get($fqcn)->sealed_methods ??= $config->seal_all_methods;
            }
        }

        foreach (self::PROPERTY_SEALED_CLASSES as $fqcn) {
            if ($provider->has($fqcn)) {
                $provider->get($fqcn)->sealed_properties ??= $config->seal_all_properties;
            }
        }
    }
}
