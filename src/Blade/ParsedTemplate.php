<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * A compiled template parsed once: {@see PreludeBuilder}, {@see ContractParser} and
 * {@see ViewReferenceCollector} all walk Blade's output, and parsing is most of what a template
 * costs. Readers must not modify the statements, which the next reader walks.
 *
 * @internal
 */
final class ParsedTemplate
{
    /** Constructing a parser re-reads PHP's own token tables, so one serves every template. */
    private static ?Parser $parser = null;

    /**
     * @param list<Stmt> $statements what an error-tolerant parse recovers
     */
    private function __construct(
        public readonly string $php,
        public readonly array $statements,
        private readonly bool $complete,
    ) {}

    /**
     * Error-tolerant, like Psalm's own parse of the shadow (StatementsProvider uses the same handler):
     * a syntax error drops the erroring statement, and an unrecoverable source (a brace imbalance)
     * leaves no statements at all.
     */
    public static function parse(string $php): self
    {
        self::$parser ??= (new ParserFactory())->createForNewestSupportedVersion();
        $errors = new Collecting();

        try {
            $statements = \array_values(self::$parser->parse($php, $errors) ?? []);
        } catch (\Throwable) {
            return new self($php, [], false);
        }

        return new self($php, $statements, !$errors->hasErrors());
    }

    /** A class, interface, trait or enum at any depth; an anonymous class declares no name. */
    public function declaresNamedClass(): bool
    {
        return (new NodeFinder())->findFirst(
            $this->statements,
            static fn(Node $node): bool => $node instanceof ClassLike && $node->name instanceof Identifier,
        ) instanceof Node;
    }

    /**
     * The statements only when the source has no syntax error: for a reader whose empty or partial
     * answer would read as "the template uses nothing more".
     *
     * @return list<Stmt>|null
     *
     * @psalm-mutation-free
     */
    public function strict(): ?array
    {
        return $this->complete ? $this->statements : null;
    }
}
