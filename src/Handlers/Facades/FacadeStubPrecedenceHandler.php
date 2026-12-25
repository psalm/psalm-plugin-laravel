<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Facades;

use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\ClassLikeStorage;

/**
 * Lets the real methods of a first-party facade stub's `@mixin` target outrank Laravel's generated `@method`
 * catalogue, by removing the conflicting pseudo-static entries once Psalm has copied them into the facade hierarchy.
 *
 * Psalm ranks a class's own `@method` above its `@mixin` (as PHPStan does), so a generated `@method static` would
 * shadow the mixin target's real method, which carries the exact types and taint sinks (`@mixin PendingRequest`,
 * `@mixin Schema\Builder`). A real method declared on the facade stub itself needs no handling: Psalm lets it
 * replace the `@method` of the vendor class.
 *
 * Application facades outside the first-party hierarchies keep their declared `@method` intent. Descendants of a
 * normalised first-party facade are normalised with their parent because Psalm has already copied the parent's
 * pseudo-method storage into them; same-name child pseudo-method intent is not recoverable at this lifecycle point.
 *
 * Once its pseudo-method is removed, {@see FacadeTaintForwardingHandler} deliberately has no pseudo target to
 * decorate: the mixin target carries the taint metadata.
 *
 * Do not promote the root's signature over every `mixed` tag instead (#1737): root params are often
 * narrower than the tag's (`Cache::get()`), which reports valid calls. Add a stub method per facade method.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1368
 */
final class FacadeStubPrecedenceHandler implements AfterCodebasePopulatedInterface
{
    private const FACADE_NAMESPACE = 'Illuminate\\Support\\Facades\\';

    private const FACADE_BASE_LOWER = 'illuminate\\support\\facades\\facade';

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $methodsToRemove = self::collectMixinShadowingMethods($codebase);

        if ($methodsToRemove === []) {
            return;
        }

        foreach ($codebase->classlike_storage_provider::getAll() as $storage) {
            foreach ($methodsToRemove as $facadeLower => $methodNames) {
                if (\strtolower($storage->name) !== $facadeLower && !isset($storage->parent_classes[$facadeLower])) {
                    continue;
                }

                foreach (\array_keys($methodNames) as $methodName) {
                    unset($storage->pseudo_static_methods[$methodName]);
                }
            }
        }
    }

    /**
     * @return array<lowercase-string, array<lowercase-string, true>>
     * @psalm-external-mutation-free
     */
    private static function collectMixinShadowingMethods(Codebase $codebase): array
    {
        $methodsToRemove = [];

        foreach ($codebase->classlike_storage_provider::getAll() as $storage) {
            if (!self::isFirstPartyFacade($storage)) {
                continue;
            }

            // Laravel's facades declare no `@mixin`, so every named mixin here comes from a plugin stub.
            foreach ($storage->namedMixins as $mixin) {
                foreach (\array_keys($storage->pseudo_static_methods) as $methodName) {
                    if (self::isPublicRealMethod($codebase, $mixin->value, $methodName)) {
                        $methodsToRemove[\strtolower($storage->name)][$methodName] = true;
                    }
                }
            }
        }

        return $methodsToRemove;
    }

    /** @psalm-mutation-free */
    private static function isFirstPartyFacade(ClassLikeStorage $storage): bool
    {
        return \str_starts_with($storage->name, self::FACADE_NAMESPACE)
            && isset($storage->parent_classes[self::FACADE_BASE_LOWER]);
    }

    /** @psalm-capabilities read-props */
    private static function isPublicRealMethod(Codebase $codebase, string $className, string $methodName): bool
    {
        try {
            $declaringId = $codebase->classlike_storage_provider->get($className)->declaring_method_ids[$methodName] ?? null;

            return $declaringId !== null
                && $codebase->methods->getStorage($declaringId)->visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC;
        } catch (\InvalidArgumentException|\UnexpectedValueException) {
            return false;
        }
    }
}
