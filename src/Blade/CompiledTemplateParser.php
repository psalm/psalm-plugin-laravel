<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node\Stmt;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Parses compiled templates and keeps the last one: {@see PreludeBuilder}, {@see ContractParser} and
 * {@see ViewReferenceCollector} each walk the same compiled output, and parsing is most of what a
 * template costs. Share one instance between the three to parse each template once.
 *
 * @internal
 */
final class CompiledTemplateParser
{
    /** Constructing a parser re-reads PHP's own token tables, so one serves every template. */
    private ?Parser $parser = null;

    private ?string $php = null;

    /** @var list<Stmt> */
    private array $statements = [];

    private bool $complete = false;

    /**
     * The statements an error-tolerant parse recovers, like Psalm's own parse of the shadow.
     *
     * @return list<Stmt>
     */
    public function recoverable(string $php): array
    {
        $this->parse($php);

        return $this->statements;
    }

    /** @return list<Stmt>|null null when the source has any syntax error */
    public function strict(string $php): ?array
    {
        $this->parse($php);

        return $this->complete ? $this->statements : null;
    }

    private function parse(string $php): void
    {
        if ($this->php === $php) {
            return;
        }

        $this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();
        $errors = new Collecting();

        try {
            $this->statements = \array_values($this->parser->parse($php, $errors) ?? []);
            $this->complete = !$errors->hasErrors();
        } catch (\Throwable) {
            $this->statements = [];
            $this->complete = false;
        }

        $this->php = $php;
    }
}
