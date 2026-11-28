<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\References;

use Psalm\Codebase;
use Psalm\Internal\MethodIdentifier;

/**
 * Writes Laravel's statically-proven indirect calls into Psalm's reference provider.
 *
 * Keeping this mutation in one small collaborator makes it difficult for handlers to
 * accidentally mark a method as a return-value reference or to mutate Psalm's method
 * storage instead of its supported reference graph.
 *
 * The two edge kinds carry different `inside_return` truth: {@see record()} is a synthetic
 * method-to-method edge for a container-resolved constructor, whose return value (the
 * constructed instance) Laravel discards after injecting it, so it stays `false`. {@see
 * recordFileReference()} is used only for relationship methods and already-proven framework
 * entrypoints, whose return value Laravel's dispatcher (eager-loading, the router, the console
 * kernel) actually consumes, so it is `true`. {@see recordClassReference()} takes the flag from the caller.
 *
 * @internal
 */
final class IndirectMethodReferenceRecorder
{
    // Not marked mutation-free: Psalm 6's FileReferenceProvider::addMethodReferenceToClassMember()
    // is not annotated mutation-free, unlike Psalm 7.
    public static function record(Codebase $codebase, MethodIdentifier $callingMethodId, MethodIdentifier $methodId): void
    {
        if ($codebase->find_unused_code === null) {
            return;
        }

        $codebase->file_reference_provider->addMethodReferenceToClassMember(
            \strtolower((string) $callingMethodId),
            \strtolower((string) $methodId),
            false,
        );
    }

    /**
     * Record "the class is alive, so Laravel calls this method / reads this property". An edge sourced
     * at the class node fires only once the class itself is reached, so an unreferenced job stays an
     * UnusedClass. No file path: addReference() would pin the class node to it and break its
     * invalidation when the class's own file changes.
     *
     * @param MethodIdentifier|array{0: string, 1: string} $target a method, or [declaring class, property]
     */
    public static function recordClassReference(
        Codebase $codebase,
        string $className,
        MethodIdentifier|array $target,
        bool $isReturnValueUsed,
    ): void {
        if ($codebase->find_unused_code === null) {
            return;
        }

        $context = new Context();
        $context->self = $className;

        if ($target instanceof MethodIdentifier) {
            $codebase->addReferenceToFunctionLike(\strtolower((string) $target), null, $context, $isReturnValueUsed);
        } else {
            $codebase->addReferenceToProperty(\strtolower($target[0]), $target[1], true, null, $context);
        }
    }

    /**
     * Record an indirect call without inventing a calling method. The plugin file is a stable,
     * non-analyzed source for this synthetic edge, so it is not removed when an application file
     * is re-analyzed during an incremental run.
     *
     * Not marked mutation-free: Psalm 6's FileReferenceProvider::addFileReferenceToClassMember()
     * is not annotated mutation-free, unlike Psalm 7.
     */
    public static function recordFileReference(Codebase $codebase, MethodIdentifier $methodId): void
    {
        if ($codebase->find_unused_code === null) {
            return;
        }

        $codebase->file_reference_provider->addFileReferenceToClassMember(
            __FILE__,
            strtolower((string) $methodId),
            true,
        );
    }
}
