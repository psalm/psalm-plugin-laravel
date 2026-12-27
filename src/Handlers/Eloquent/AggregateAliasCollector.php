<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\AggregateCallParser;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\AggregateEntry;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;

/**
 * Every literal `'relation as alias'` aggregate of the project, keyed by alias, so that
 * {@see ModelAggregatePropertyHandler} knows the name outside the data flow that loaded it.
 *
 * Collected once, before the analysis workers fork: they all inherit the same map, whatever the thread count
 * and file order. A declaration in a file Psalm does not scan (`psalm one-file.php`) is not seen.
 *
 * @internal
 */
final class AggregateAliasCollector implements AfterCodebasePopulatedInterface
{
    /** @var array<string, non-empty-array<string, AggregateEntry>> */
    private static array $aliases = [];

    public static function reset(): void
    {
        self::$aliases = [];
    }

    /** @return array<string, AggregateEntry> */
    public static function entries(string $alias): array
    {
        return self::$aliases[$alias] ?? [];
    }

    /** @inheritDoc */
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();

        // Psalm's MCP session dispatches this again after a reload, without re-initializing the plugin.
        self::reset();
        ModelAggregatePropertyHandler::reset();

        foreach ($codebase->file_storage_provider::getAll() as $storage) {
            if ($codebase->config->isInProjectDirs($storage->file_path)) {
                self::collectFile($codebase, $storage->file_path);
                // getContents() keeps what it reads in a static map, which every forked worker would inherit.
                $codebase->file_provider->forgetContents($storage->file_path);
            }
        }

        // The union of several entries must not depend on the order the files were scanned in.
        foreach (self::$aliases as &$entries) {
            \ksort($entries);
        }
    }

    private static function collectFile(Codebase $codebase, string $filePath): void
    {
        try {
            $code = $codebase->file_provider->getContents($filePath);
        } catch (\UnexpectedValueException) {
            return;
        }

        // Cheap textual prefilter: most files neither call a loader nor hold an `x as y` string.
        if (
            \preg_match('/(?:with|load)(?:count|exists|sum|min|max|avg)\s*\(/i', $code) !== 1
            || \preg_match('/[\'"][^\'"\s]+ as [^\'"\s]+[\'"]/i', $code) !== 1
        ) {
            return;
        }

        $calls = (new NodeFinder())->find(
            $codebase->getStatementsForFile($filePath),
            static fn(Node $node): bool => $node instanceof MethodCall
                || $node instanceof NullsafeMethodCall
                || $node instanceof StaticCall,
        );

        /** @var MethodCall|NullsafeMethodCall|StaticCall $call */
        foreach ($calls as $call) {
            $described = $call->name instanceof Identifier
                ? AggregateCallParser::describe(\strtolower($call->name->name))
                : null;

            if ($described === null || $call->isFirstClassCallable()) {
                continue;
            }

            foreach (AggregateCallParser::entries($described[0], $call->getArgs()) as $entry) {
                // Without a literal column no conventional name matches, even one spelled like the default.
                if ($entry->column === '' || $entry->alias !== AggregateCallParser::defaultAlias($entry->relation, $entry->function, $entry->column)) {
                    self::$aliases[$entry->alias]["{$entry->function} {$entry->relation} {$entry->column}"] = $entry;
                }
            }
        }
    }
}
