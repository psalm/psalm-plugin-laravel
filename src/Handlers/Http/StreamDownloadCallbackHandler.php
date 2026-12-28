<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Http;

use Illuminate\Contracts\Routing\ResponseFactory as ResponseFactoryContract;
use Illuminate\Routing\ResponseFactory;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\Plugin\EventHandler\Event\MethodParamsProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodParamsProviderInterface;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\StatementsSource;
use Psalm\Type\Union;

/**
 * Marks the closure given to `streamDownload($callback, $name)` `@psalm-cli-only`: the browser saves what it
 * prints instead of rendering it, so only the HTML taints are dropped, as for a terminal.
 * Accepted gap: a `$name` that is null at runtime sends no `Content-Disposition` header, so XSS there is missed.
 *
 * Both providers only hook in before the callback is analyzed and never answer: Psalm asks for the params of a
 * real method, and for the return type of a facade's `@method`.
 */
final class StreamDownloadCallbackHandler implements MethodParamsProviderInterface, MethodReturnTypeProviderInterface
{
    /** @inheritDoc */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [
            ResponseFactory::class,
            ResponseFactoryContract::class,
            ...FacadeMapProvider::getFacadeClasses(ResponseFactory::class),
        ];
    }

    /** @inheritDoc */
    #[\Override]
    public static function getMethodParams(MethodParamsProviderEvent $event): ?array
    {
        self::markCallback($event->getMethodNameLowercase(), $event->getCallArgs() ?? [], $event->getStatementsSource());

        return null;
    }

    /** @inheritDoc */
    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        self::markCallback($event->getMethodNameLowercase(), $event->getCallArgs(), $event->getSource());

        return null;
    }

    /** @param list<Arg> $args */
    private static function markCallback(string $method, array $args, ?StatementsSource $source): void
    {
        if ($method !== 'streamdownload' || !$source instanceof StatementsSource || ArgUtil::hasUnpack($args)) {
            return;
        }

        $callback = ArgUtil::byNameOrPosition($args, 0, 'callback')?->value;
        $name = ArgUtil::byNameOrPosition($args, 1, 'name')?->value;

        if ((!$callback instanceof Closure && !$callback instanceof ArrowFunction)
            || !$name instanceof Expr
            || ($name instanceof ConstFetch && $name->name->toLowerString() === 'null')
            || ArgUtil::byNameOrPosition($args, 3, 'disposition') instanceof Arg
        ) {
            return;
        }

        // Same id scheme as Psalm's ClosureAnalyzer.
        $path = $source->getFilePath();
        $id = \strtolower($path) . ":{$callback->getLine()}:{$callback->getStartFilePos()}:-:closure";
        $source->getCodebase()->getClosureStorage($path, $id)->cli_only = true;
    }
}
