<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\References;

use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\MethodIdentifier;

/**
 * Writes Laravel's statically-proven indirect calls into Psalm's file reference provider.
 *
 * Keeping this mutation in one small collaborator makes it difficult for handlers to mutate Psalm's
 * method storage instead of its supported reference graph.
 *
 * Psalm 6 has neither `Codebase::addReferenceToFunctionLike()` nor a reachability graph: a member counts as used once
 * anything references it, and Psalm checks the members only of a class that is itself referenced. So an unreferenced
 * job stays an UnusedClass here too, but what only that class uses is not reported.
 *
 * Call it when Psalm analyses the file of the caller (AfterFileAnalysis): Psalm drops the references of a changed file
 * before it analyses it, also those recorded in AfterCodebasePopulated.
 *
 * @internal
 */
final class IndirectMethodReferenceRecorder
{
    /**
     * Record that Laravel calls a method or reads a property.
     *
     * @param Context|string $caller the context of a class, or the path of the file that makes the call
     * @param MethodIdentifier|array{0: string, 1: string} $target a method, or [declaring class, property]
     */
    public static function record(
        Codebase $codebase,
        Context|string $caller,
        MethodIdentifier|array $target,
        bool $isReturnValueUsed,
    ): void {
        $filePath = self::callerFile($codebase, $caller);

        if ($target instanceof MethodIdentifier) {
            $codebase->file_reference_provider->addFileReferenceToClassMember($filePath, \strtolower((string) $target), $isReturnValueUsed);
        } else {
            $codebase->file_reference_provider->addFileReferenceToClassProperty($filePath, \strtolower($target[0]) . '::$' . $target[1]);
        }
    }

    /**
     * Record that Laravel passes the first parameter of a method, so it counts as used.
     */
    public static function recordFirstParamUse(Codebase $codebase, MethodIdentifier $method, string $class): void
    {
        $codebase->file_reference_provider->addMethodParamUse(\strtolower((string) $method), 0, \strtolower($class) . '::' . $method->method_name);
    }

    /**
     * Record that Laravel uses a class.
     *
     * @param Context|string $caller as in {@see self::record()}
     */
    public static function recordClass(Codebase $codebase, Context|string $caller, string $class): void
    {
        $codebase->file_reference_provider->addNonMethodReferenceToClass(self::callerFile($codebase, $caller), \strtolower($class));
    }

    /**
     * The file that Psalm invalidates the reference with.
     *
     * @psalm-mutation-free
     */
    private static function callerFile(Codebase $codebase, Context|string $caller): string
    {
        if (\is_string($caller)) {
            return $caller;
        }

        $self = \strtolower($caller->self ?? '');
        $location = $codebase->classlike_storage_provider->has($self)
            ? $codebase->classlike_storage_provider->get($self)->location
            : null;

        return $location->file_path ?? __FILE__;
    }
}
