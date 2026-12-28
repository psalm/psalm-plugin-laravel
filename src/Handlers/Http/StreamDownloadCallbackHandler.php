<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Http;

use Illuminate\Contracts\Routing\ResponseFactory as ResponseFactoryContract;
use Illuminate\Routing\ResponseFactory;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\StaticCall;
use Psalm\Context;
use Psalm\Internal\Analyzer\Statements\ExpressionAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Codebase\TaintFlowGraph;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\Plugin\EventHandler\Event\MethodParamsProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodParamsProviderInterface;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\StatementsSource;
use Psalm\Type\Union;

/**
 * Marks the closure literal given to `streamDownload()` `@psalm-cli-only`, so what it echoes/prints is not
 * reported as TaintedHtml: the browser saves an attachment instead of rendering it. Psalm has no flag for
 * "output that is not HTML", and this one does the same: other sinks and printed secrets still apply.
 * Side effect: a CLI-only function called from the callback is not reported as CliOnlyCall.
 *
 * Laravel sends the `Content-Disposition` header only when `$name` is not null, and `$disposition` may be
 * 'inline', so both arguments have to prove the attachment by type. A `mixed` name proves nothing.
 *
 * The two providers only serve as hooks that know the receiver before the callback is analyzed, and never
 * answer: Psalm asks for the params of a real method, and for the return type of a facade's `@method`.
 * As the arguments have no types yet, they are analyzed here on a cloned context.
 *
 * Output of a method the callback calls stays reported: the method may also run outside of the download.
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
        if ($event->getMethodNameLowercase() === 'streamdownload') {
            self::markCallback($event->getCallArgs() ?? [], $event->getStatementsSource(), $event->getContext());
        }

        return null;
    }

    /** @inheritDoc */
    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        if ($event->getMethodNameLowercase() === 'streamdownload' && $event->getStmt() instanceof StaticCall) {
            self::markCallback($event->getCallArgs(), $event->getSource(), $event->getContext());
        }

        return null;
    }

    /** @param list<Arg> $args */
    private static function markCallback(array $args, ?StatementsSource $source, ?Context $context): void
    {
        if (!$source instanceof StatementsAnalyzer
            || !$source->taint_flow_graph instanceof TaintFlowGraph
            || !$context instanceof Context
            || ArgUtil::hasUnpack($args)
        ) {
            return;
        }

        $callback = ArgUtil::byNameOrPosition($args, 0, 'callback')?->value;

        if (($callback instanceof Closure || $callback instanceof ArrowFunction)
            && self::provesAttachment($args, $source, $context)
        ) {
            // Same id scheme as Psalm's ClosureAnalyzer.
            $closureId = \strtolower($source->getFilePath())
                . ':' . $callback->getLine()
                . ':' . (int) $callback->getAttribute('startFilePos')
                . ':-:closure';

            $source->getCodebase()->getClosureStorage($source->getFilePath(), $closureId)->cli_only = true;
        }
    }

    /** @param list<Arg> $args */
    private static function provesAttachment(array $args, StatementsAnalyzer $source, Context $context): bool
    {
        $disposition = ArgUtil::byNameOrPosition($args, 3, 'disposition');

        if ($disposition instanceof Arg) {
            $type = self::typeOf($disposition, $source, $context);

            if (!$type instanceof Union
                || !$type->isSingleStringLiteral()
                || $type->getSingleStringLiteral()->value !== 'attachment'
            ) {
                return false;
            }
        }

        $name = ArgUtil::byNameOrPosition($args, 1, 'name');
        $type = $name instanceof Arg ? self::typeOf($name, $source, $context) : null;

        return $type instanceof Union && !$type->isNullable() && !$type->hasMixed() && !$type->hasTemplate();
    }

    /** Psalm analyzes the argument again later, so the file's type-coverage counters are restored. */
    private static function typeOf(Arg $arg, StatementsAnalyzer $source, Context $context): ?Union
    {
        $probe = clone $context;
        $probe->inside_call = true;
        $analyzer = $source->getCodebase()->analyzer;
        $filePath = $source->getFilePath();
        $counts = $analyzer->getMixedCountsForFile($filePath);

        try {
            ExpressionAnalyzer::analyze($source, $arg->value, $probe);
        } finally {
            $analyzer->setMixedCountsForFile($filePath, $counts);
        }

        return $source->getNodeTypeProvider()->getType($arg->value);
    }
}
