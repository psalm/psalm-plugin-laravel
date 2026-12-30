<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\References;

use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\MethodIdentifier;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;

/**
 * Writes Laravel's statically-proven indirect calls into Psalm's code-use graph via
 * {@see Codebase::addReferenceToFunctionLike()} and its class and property siblings, and the parameters
 * that Laravel passes into the parameter uses of its file reference provider.
 *
 * Keeping this mutation in one small collaborator makes it difficult for handlers to mutate Psalm's
 * method storage instead of its supported reference graph.
 *
 * Call it while Psalm analyses the caller: from the return type provider of a call that Psalm analyses, otherwise in
 * AfterFileAnalysis of the caller's file. Psalm drops the edges of a file before it analyses it, also those recorded in
 * AfterCodebasePopulated.
 *
 * @internal
 */
final class IndirectMethodReferenceRecorder
{
    /**
     * Record that Laravel calls a method or reads a property.
     *
     * @param Context|string $caller the context of a class: only once the class itself is reached, so an
     *     unreferenced job stays an UnusedClass; the path of the file declaring it: always, as if the top-level
     *     code of the file made the call
     * @param MethodIdentifier|array{0: string, 1: string} $target a method, or [declaring class, property]
     */
    public static function record(
        Codebase $codebase,
        Context|string $caller,
        MethodIdentifier|array $target,
        bool $isReturnValueUsed,
    ): void {
        [$context, $filePath] = $caller instanceof Context ? [$caller, null] : [null, $caller];

        if ($target instanceof MethodIdentifier) {
            $codebase->addReferenceToFunctionLike(\strtolower((string) $target), null, $context, $isReturnValueUsed, $filePath);
        } else {
            $codebase->addReferenceToProperty(\strtolower($target[0]), $target[1], true, null, $context, $filePath);
        }
    }

    /**
     * Record that Laravel forwards the analysed call to a method of another class. Psalm's own lookup writes the edges,
     * so they are those of a direct call: also to the interface and overridden methods, and with the use of the result.
     *
     * @param lowercase-string $method
     * @return bool whether the class has the method
     */
    public static function recordForwardedCall(MethodReturnTypeProviderEvent $event, string $class, string $method): bool
    {
        $source = $event->getSource();
        $codebase = $source->getCodebase();
        $context = $event->getContext();

        return $codebase->methodExists(
            new MethodIdentifier($class, $method),
            $context->calling_method_id,
            $codebase->collect_locations ? $event->getCodeLocation() : null,
            $context->collect_initializations ? null : $source,
            $source->getFilePath(),
            false,
            $context->insideUse(),
        );
    }

    /**
     * Record that Laravel passes a parameter of a method, so it counts as used.
     */
    public static function recordParamUse(Codebase $codebase, MethodIdentifier $method, int $offset, string $class, string $filePath): void
    {
        // Psalm keeps one file per [method][offset][referencing ID]: the ID names the class that has the method, so two
        // classes inheriting one method do not overwrite each other.
        $codebase->file_reference_provider->addMethodParamUse(\strtolower((string) $method), $offset, \strtolower($class) . '::' . $method->method_name, $filePath);
    }

    /**
     * Record that Laravel uses a class.
     *
     * @param Context|string $caller as in {@see self::record()}
     */
    public static function recordClass(Codebase $codebase, Context|string $caller, string $class): void
    {
        [$context, $filePath] = $caller instanceof Context ? [$caller, null] : [null, $caller];

        $codebase->addReferenceToClass(\strtolower($class), null, $context, $filePath);
    }
}
