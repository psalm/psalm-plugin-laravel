<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\References;

use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Codebase\CodeUseGraph;
use Psalm\Internal\MethodIdentifier;

/**
 * Writes Laravel's statically-proven indirect calls into Psalm's code-use graph via
 * {@see Codebase::addReferenceToFunctionLike()} and its class and property siblings, the parameters
 * that Laravel passes into the parameter uses of its file reference provider, and a use that follows from one that
 * Psalm recorded as an edge of the graph itself.
 *
 * Keeping this mutation in one small collaborator makes it difficult for handlers to mutate Psalm's
 * method storage instead of its supported reference graph.
 *
 * Call it when Psalm analyses the file of the caller (AfterFileAnalysis): Psalm drops the edges of a file before it
 * analyses it, also those recorded in AfterCodebasePopulated.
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
     * Record that Laravel passes a parameter of a method, so it counts as used.
     */
    public static function recordParamUse(Codebase $codebase, MethodIdentifier $method, int $offset, string $class, string $filePath): void
    {
        // Psalm keeps one file per [method][offset][referencing ID]: the ID names the class that has the method, so two
        // classes inheriting one method do not overwrite each other.
        $codebase->file_reference_provider->addMethodParamUse(\strtolower((string) $method), $offset, \strtolower($class) . '::' . $method->method_name, $filePath);
    }

    /**
     * Record that code which Psalm recorded as a use of one class also uses another.
     *
     * @param string $sourceNode the node of the code-use graph that uses the first class
     */
    public static function recordClassFromNode(Codebase $codebase, string $sourceNode, string $class): void
    {
        $codebase->code_use_graph->addEdge($sourceNode, CodeUseGraph::classNode(\strtolower($class)));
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
