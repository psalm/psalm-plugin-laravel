--FILE--
<?php declare(strict_types=1);

use Illuminate\Console\Command;

// getHelp() is declared by Symfony's Command, which stays unmarked: see the known gap in
// CliOnlyConsoleCodeHandler's docblock.
final class ImportCommand extends Command
{
    #[\Override]
    public function getHelp(): string
    {
        return 'Imports the data.';
    }
}
?>
--EXPECTF--
CliOnlyCall on line %d: The method ImportCommand::getHelp() only runs from the command line (@psalm-cli-only), but overrides Symfony\Component\Console\Command\Command::getHelp(), whose calls may run it outside of it: mark that one @psalm-cli-only too, or start this one with a check that it runs from the command line, like if (PHP_SAPI !== 'cli') { throw ...; }
