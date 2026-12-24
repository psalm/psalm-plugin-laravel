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
     * @todo-by >v7.50.0 drop this escape: Psalm then keeps the unpacked arguments of the returned argv off the program (https://github.com/vimeo/psalm/issues/18075)
     */
    public static function command(string $psalmBin, array $arguments): array
    {
        return [\PHP_BINARY, $psalmBin, ...$arguments];
    }
}
