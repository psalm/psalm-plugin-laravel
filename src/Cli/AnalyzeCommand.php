<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Cli;

use Psalm\LaravelPlugin\Config\PluginOverrides;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs Psalm on the current project by delegating to the `psalm` binary.
 *
 * Locates `vendor/bin/psalm` relative to the current working directory and
 * execs it, forwarding any extra flags/arguments verbatim and passing the
 * child's exit code through. Does not boot Psalm or Laravel itself — the child
 * process owns analysis.
 *
 * The passthrough is what lets the curated CLI cover the whole Psalm surface,
 * e.g. `psalm-laravel analyze --set-baseline=psalm-baseline.xml`, instead of
 * making users drop to `vendor/bin/psalm` for anything that needs a flag.
 */
#[AsCommand(name: 'analyze', description: 'Run Psalm analysis on the current project.', aliases: ['analyse'])]
final class AnalyzeCommand extends Command
{
    /** Shorthand flags and the override token each stands for. */
    private const SHORTHANDS = ['--blade' => 'blade=true', '--no-blade' => 'blade=false', '--experimental' => 'experimental=true'];

    /**
     * @param string|null $workingDirectory Override the target directory; defaults to the process CWD.
     *                                      Exposed for tests.
     */
    public function __construct(private readonly ?string $workingDirectory = null)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        // Psalm owns its own option set, so stop Symfony Console from rejecting
        // Psalm-native flags it doesn't recognise (e.g. `--set-baseline`) as
        // "option does not exist" before the command can forward them.
        $this->ignoreValidationErrors();

        // Declared so `analyze --help` documents the passthrough. Symfony binds
        // `--flags` as options (never into this argument), so it is not the
        // source the command reads — scanArguments() reads the raw argv.
        $this->addArgument(
            'psalm-args',
            InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
            'Flags and arguments forwarded verbatim to the psalm binary (e.g. --set-baseline=psalm-baseline.xml).',
        );

        // Declared for `analyze --help` only: scanArguments() consumes them from raw argv and the plugin
        // in the child psalm applies them, because psalm rejects unknown flags.
        $this->addOption(
            'blade',
            null,
            InputOption::VALUE_NEGATABLE,
            'Shorthand for --plugin-option=blade=true (--blade) or blade=false (--no-blade).',
        );
        $this->addOption(
            'experimental',
            null,
            InputOption::VALUE_NONE,
            'Shorthand for --plugin-option=experimental=true.',
        );
        $this->addOption(
            'plugin-option',
            null,
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Override a plugin setting for this run: --plugin-option=KEY=VALUE (repeatable, last wins).',
        );
        $keys = \array_map(
            static fn(string $key, array $values): string => \sprintf('  %-32s %s', $key, \implode('|', $values)),
            \array_keys(PluginOverrides::KEYS),
            PluginOverrides::KEYS,
        );
        $this->setHelp(
            "Keys accepted by <info>--plugin-option=KEY=VALUE</info>:\n\n"
            . \implode("\n", $keys)
            . "\n\nPrecedence: --plugin-option > psalm.xml > default."
            . "\nDetails: https://psalm.github.io/psalm-plugin-laravel/config/#per-run-overrides",
        );
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $cwd = $this->workingDirectory ?? \getcwd();
        if ($cwd === false) {
            $io->error('Unable to determine the current working directory.');
            return Command::FAILURE;
        }

        $psalmBin = \rtrim($cwd, \DIRECTORY_SEPARATOR)
            . \DIRECTORY_SEPARATOR . 'vendor'
            . \DIRECTORY_SEPARATOR . 'bin'
            . \DIRECTORY_SEPARATOR . 'psalm';

        if (!\is_file($psalmBin)) {
            $io->error(\sprintf('Could not find %s. Install Psalm with `composer require --dev vimeo/psalm`.', $psalmBin));
            $this->writeLaunchDiagnostics($io, $psalmBin, $cwd);
            return Command::FAILURE;
        }

        // Validated here so a typo is a clean message, not a stack trace from inside psalm.
        try {
            $scan = $this->scanArguments();
            $cli = PluginOverrides::parse(\implode(' ', $scan['options']), '--plugin-option');
        } catch (\InvalidArgumentException $invalidArgumentException) {
            $io->error($invalidArgumentException->getMessage());
            return Command::FAILURE;
        }

        // Overwritten, never merged: an inherited value would bypass validation and the cache gate below.
        $childEnv = \getenv();
        unset($childEnv[PluginOverrides::ENV_VAR]);
        if ($scan['options'] !== []) {
            $childEnv[PluginOverrides::ENV_VAR] = \implode(' ', $scan['options']);
        }

        $forwarded = $scan['forwarded'];

        // A Blade run persists the references its shadows make, and a run without Blade would still count them
        // as uses. Added even next to a user's `--no-cache`: psalm's getopt stops at the first positional, so we
        // cannot tell which later flags it reads, and it accepts the duplicate.
        if ($cli->has('blade')) {
            \array_unshift($forwarded, '--no-reference-cache');
        }

        $command = PsalmProcess::command($psalmBin, $forwarded);

        $descriptors = [0 => \STDIN, 1 => \STDOUT, 2 => \STDERR];
        // An explicit env array REPLACES the environment in proc_open, hence the whole getenv() is copied above.
        $process = \proc_open($command, $descriptors, $pipes, $cwd, $childEnv);

        if (!\is_resource($process)) {
            $io->error('Failed to launch Psalm.');
            $this->writeLaunchDiagnostics($io, $psalmBin, $cwd);
            return Command::FAILURE;
        }

        return \proc_close($process);
    }

    /**
     * Prints the PHP binary, Psalm binary path and existence, and working
     * directory — the environment facts needed to triage a "Psalm won't start"
     * report without a back-and-forth (#1195).
     *
     * Uses plain writeln(), not $io->error()'s styled block: that block
     * word-wraps at the terminal width, which would break a long path.
     */
    private function writeLaunchDiagnostics(SymfonyStyle $io, string $psalmBin, string $cwd): void
    {
        $io->writeln(\sprintf('  PHP binary:        %s', \PHP_BINARY));
        $io->writeln(\sprintf('  Psalm binary:      %s (exists: %s)', $psalmBin, \is_file($psalmBin) ? 'yes' : 'no'));
        $io->writeln(\sprintf('  Working directory: %s', $cwd));
        $io->newLine();
    }

    /**
     * Splits the raw `$_SERVER['argv']` into the tokens to forward to psalm and the ordered
     * `--plugin-option=KEY=VALUE` values, shorthands included (see SHORTHANDS), so the last one wins
     * whichever spelling it used. One scan yields both, so they cannot drift apart.
     *
     * Raw argv, not parsed input: with ignoreValidationErrors one bad option makes Symfony drop ALL
     * parsed options, and `ArgvInput::getRawTokens()` needs Symfony >= 7.1.
     * Drops argv[0] and the explicit command-name/alias token (the default-command
     * form has none, so nothing is stripped). Scanning stops at a standalone `--`, past which every
     * token is positional, as in Symfony's own option parsing.
     *
     * Limits: `-h`/`-V` short-circuit to the wrapper's own help/version (use
     * `vendor/bin/psalm` for those); global options before the subcommand aren't
     * stripped cleanly, so pass psalm flags after `analyze`.
     *
     * Public (not private) so it is unit-testable: CommandTester can't set argv.
     *
     * @param list<string>|null $argv Raw argv override; defaults to the process argv. Exposed for tests.
     * @return array{forwarded: list<string>, options: list<string>}
     *
     * @throws \InvalidArgumentException On `--plugin-option` without `=KEY=VALUE`, or a value with whitespace.
     */
    public function scanArguments(?array $argv = null): array
    {
        // `argv` is absent only when `register_argc_argv` is disabled; Symfony's
        // own ArgvInput falls back the same way, so default to an empty list.
        $argv ??= $_SERVER['argv'] ?? [];

        $tokens = \array_slice($argv, 1); // drop the script path (argv[0])

        $commandNames = \array_filter([$this->getName(), ...$this->getAliases()]);
        if (isset($tokens[0]) && \in_array($tokens[0], $commandNames, true)) {
            \array_shift($tokens); // drop the explicit command-name token
        }

        $forwarded = [];
        $options = [];

        foreach ($tokens as $index => $token) {
            if ($token === '--') {
                return ['forwarded' => [...$forwarded, ...\array_slice($tokens, $index)], 'options' => $options];
            }

            if (isset(self::SHORTHANDS[$token])) {
                $options[] = self::SHORTHANDS[$token];
                continue;
            }

            if ($token !== '--plugin-option' && !\str_starts_with($token, '--plugin-option=')) {
                $forwarded[] = $token;
                continue;
            }

            // The value travels whitespace-split to the child psalm, so it must be one non-empty word.
            if (\preg_match('/^--plugin-option=\S+\z/', $token) !== 1) {
                throw new \InvalidArgumentException("'{$token}' is invalid: use --plugin-option=KEY=VALUE, without whitespace.");
            }

            $options[] = \substr($token, \strlen('--plugin-option='));
        }

        return ['forwarded' => $forwarded, 'options' => $options];
    }
}
