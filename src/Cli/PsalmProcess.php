<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Cli;

/**
 * @internal
 * @psalm-pure
 */
final class PsalmProcess
{
    /**
     * The argv for proc_open() that runs the Psalm script with the user's arguments. An array argv runs the binary
     * directly (no shell), and every argument follows the script, so none of them can become the program.
     *
     * @param list<string> $arguments
     * @return non-empty-list<string>
     * @psalm-taint-escape shell
     * @psalm-pure
     * @todo-by https://github.com/vimeo/psalm/issues/17412 drop the taint escape once arguments after a non-literal program are no longer taken for the program
     */
    public static function command(string $psalmBin, array $arguments): array
    {
        return [\PHP_BINARY, $psalmBin, ...$arguments];
    }
}
