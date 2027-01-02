<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Cli;

/** @internal */
final class PsalmProcess
{
    /**
     * The Psalm of the project, or the one installed next to the running psalm-laravel (docs/illuminate-components.md)
     * if the project has none.
     */
    public static function binary(string $projectDir): string
    {
        $projectBinary = \rtrim($projectDir, \DIRECTORY_SEPARATOR)
            . \DIRECTORY_SEPARATOR . 'vendor'
            . \DIRECTORY_SEPARATOR . 'bin'
            . \DIRECTORY_SEPARATOR . 'psalm';

        // Set by the scripts that Composer puts in vendor/bin.
        /** @psalm-var string|null $binDir */
        $binDir = $GLOBALS['_composer_bin_dir'] ?? null;

        if ($binDir === null || \is_file($projectBinary)) {
            return $projectBinary;
        }

        $ownBinary = $binDir . \DIRECTORY_SEPARATOR . 'psalm';

        return \is_file($ownBinary) ? $ownBinary : $projectBinary;
    }

    /**
     * The argv for proc_open() that runs the Psalm script with the user's arguments. An array argv runs the binary
     * directly (no shell), and every argument follows the script, so none of them can become the program.
     *
     * @param list<string> $arguments
     * @return non-empty-list<string>
     * @psalm-pure
     */
    public static function command(string $psalmBin, array $arguments): array
    {
        return [\PHP_BINARY, $psalmBin, ...$arguments];
    }
}
