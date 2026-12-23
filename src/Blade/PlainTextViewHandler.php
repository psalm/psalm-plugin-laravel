<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

use Illuminate\Support\Str;
use Illuminate\View\ViewName;
use PhpParser\Node;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveCallTaintsEvent;
use Psalm\Plugin\EventHandler\Event\BeforeFileAnalysisEvent;
use Psalm\Plugin\EventHandler\RemoveCallTaintsInterface;
use Psalm\Type\TaintKind;

/**
 * Masks HTML and quote taints at the `echo` / `print` operands of the templates `<plainTextView>` selects.
 *
 * Do not replace it with `markFileAsCliOnly()` (hides `CliOnlyCall` and propagates through `include`), or
 * with `RemoveTaintsInterface` (can edit a return edge shared with unrelated callers, vimeo/psalm#11924).
 * A text mail call does not prove a text-only view: `Mailer::render()` returns the text view for previews.
 *
 * @internal
 */
final class PlainTextViewHandler implements BeforeFileAnalysisInterface, RemoveCallTaintsInterface
{
    /** @var list<string> */
    private static array $patterns = [];

    /** @var array<string, array<int, int>> shadow path => operand start => operand end */
    private static array $operands = [];

    /** @param list<string> $patterns */
    public static function init(array $patterns): void
    {
        self::$patterns = \array_map(ViewName::normalize(...), $patterns);
    }

    public static function reset(): void
    {
        self::$patterns = [];
        self::$operands = [];
    }

    #[\Override]
    public static function beforeAnalyzeFile(BeforeFileAnalysisEvent $event): void
    {
        $path = $event->getStatementsSource()->getFilePath();
        $entry = ShadowRegistry::entryFor($path);

        if (!$entry instanceof ShadowEntry) {
            return;
        }

        foreach (ViewReferenceRegistry::namesFor($entry->templatePath) as $name) {
            if (Str::is(self::$patterns, $name)) {
                self::$operands[$path] = self::outputOperands($event->getStmts());

                return;
            }
        }
    }

    #[\Override]
    public static function removeCallTaints(AddRemoveCallTaintsEvent $event): int
    {
        $id = $event->getFunctionId();

        if (($id !== 'echo' && $id !== 'print') || $event->getArgumentOffset() === null) {
            return 0;
        }

        $location = $event->getCodeLocation();

        return (self::$operands[$location->file_path][$location->raw_file_start] ?? null) === $location->raw_file_end
            ? TaintKind::INPUT_HTML | TaintKind::INPUT_HAS_QUOTES
            : 0;
    }

    /**
     * @param list<Stmt> $statements
     * @return array<int, int>
     */
    private static function outputOperands(array $statements): array
    {
        $visitor = new class extends NodeVisitorAbstract {
            /** @var array<int, int> */
            public array $positions = [];

            #[\Override]
            public function enterNode(Node $node): ?int
            {
                // Named declarations and methods can be called outside the template.
                if ($node instanceof Stmt\Function_ || $node instanceof Stmt\ClassLike) {
                    return NodeVisitor::DONT_TRAVERSE_CHILDREN;
                }

                if ($node instanceof Print_) {
                    $expr = $node->expr;
                    $this->positions[$expr->getStartFilePos()] = $expr->getEndFilePos();
                } elseif ($node instanceof Stmt\Echo_) {
                    foreach ($node->exprs as $expr) {
                        $this->positions[$expr->getStartFilePos()] = $expr->getEndFilePos();
                    }
                }

                return null;
            }
        };

        (new NodeTraverser($visitor))->traverse($statements);

        return $visitor->positions;
    }
}
