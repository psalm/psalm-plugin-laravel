<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Rules;

use Illuminate\View\Factory;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\MethodAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\IssueBuffer;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Issues\SharedViewWriteDuringRequest;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Flags `share()` on the view factory written directly in a middleware `handle()`/`terminate()`
 * or a controller action, as {@see SharedViewWriteDuringRequest}. Octane reuses the factory across
 * requests and refreshes only its container and `app`, so a shared value outlives its request.
 *
 * Diagnostic only, registered only when `findSharedViewWriteDuringRequest` is on: always returns null.
 *
 * Writes in nested closures or behind a helper method are not followed.
 */
final class SharedViewWriteDuringRequestHandler implements MethodReturnTypeProviderInterface
{
    /** @inheritDoc */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return \array_values(\array_unique([
            Factory::class,
            \Illuminate\Contracts\View\Factory::class,
            \Illuminate\Support\Facades\View::class,
            ...FacadeMapProvider::getFacadeClasses(Factory::class),
        ]));
    }

    /** @inheritDoc */
    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        if ($event->getMethodNameLowercase() !== 'share' || $event->getStmt()->isFirstClassCallable()) {
            return null;
        }

        // Closures and arrow functions inherit `calling_method_id`, so the analyzer type tells a method body apart.
        $source = $event->getSource();
        if (!$source instanceof StatementsAnalyzer || !$source->getSource() instanceof MethodAnalyzer) {
            return null;
        }

        $method = self::requestHandlerName($source->getCodebase(), $event->getContext());

        if ($method !== null) {
            IssueBuffer::accepts(
                new SharedViewWriteDuringRequest(
                    "View::share() in {$method}() writes to the view factory that Octane keeps between requests. "
                    . 'Pass the value to the view, or reset it on every request.',
                    $event->getCodeLocation(),
                ),
                $source->getSuppressedIssues(),
            );
        }

        return null;
    }

    /**
     * `Class::method` of the enclosing middleware method or controller action, null for any other method.
     *
     * @psalm-capabilities read-props
     */
    private static function requestHandlerName(Codebase $codebase, Context $context): ?string
    {
        $callingMethodId = $context->calling_method_id;
        $class = $context->self;
        if ($callingMethodId === null || $class === null) {
            return null;
        }

        try {
            $methodId = $codebase->methods->getDeclaringMethodId(MethodIdentifier::wrap($callingMethodId));
            if (!$methodId instanceof MethodIdentifier) {
                return null;
            }

            $method = $codebase->methods->getStorage($methodId);
        } catch (\InvalidArgumentException|\UnexpectedValueException|UnpopulatedClasslikeException) {
            return null;
        }

        $casedName = $method->cased_name ?? '';
        $name = \strtolower($casedName);
        if (!self::isMiddlewareMethod($codebase, $name, $method) && !self::isControllerAction($codebase, $class, $name, $method)) {
            return null;
        }

        $namespaceEnd = \strrpos($class, '\\');

        return \substr($class, $namespaceEnd === false ? 0 : $namespaceEnd + 1) . '::' . $casedName;
    }

    /**
     * `terminate($request, ...)`, or `handle($request, Closure $next)`: job middleware takes no request.
     *
     * @psalm-capabilities read-props
     */
    private static function isMiddlewareMethod(Codebase $codebase, string $name, MethodStorage $method): bool
    {
        if ($name !== 'handle' && $name !== 'terminate') {
            return false;
        }

        if ($name === 'handle') {
            $next = ($method->params[1] ?? null)?->signature_type;
            if (!self::isSingleObjectOf($codebase, $next, \Closure::class)) {
                return false;
            }
        }

        // Illuminate's request extends Symfony's.
        return self::isSingleObjectOf(
            $codebase,
            ($method->params[0] ?? null)?->type,
            \Symfony\Component\HttpFoundation\Request::class,
        );
    }

    /**
     * @param class-string $ancestor
     *
     * @psalm-capabilities read-props
     */
    private static function isSingleObjectOf(Codebase $codebase, ?Union $type, string $ancestor): bool
    {
        if (!$type instanceof Union || !$type->isSingleAtomic()) {
            return false;
        }

        $atomic = $type->getSingleAtomic();

        return $atomic instanceof TNamedObject && ClassLineage::isA($codebase, $atomic->value, $ancestor);
    }

    /**
     * A public helper on an abstract base controller is no action.
     *
     * @psalm-capabilities read-props
     */
    private static function isControllerAction(Codebase $codebase, string $class, string $name, MethodStorage $method): bool
    {
        if (
            $method->visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC
            || $method->is_static
            || ($name !== '__invoke' && \str_starts_with($name, '__'))
        ) {
            return false;
        }

        $storage = ClassLineage::storage($codebase, $class);

        return $storage instanceof \Psalm\Storage\ClassLikeStorage
            && !$storage->abstract
            && (\str_ends_with($storage->name, 'Controller')
                || ClassLineage::isA($codebase, $class, \Illuminate\Routing\Controller::class));
    }
}
