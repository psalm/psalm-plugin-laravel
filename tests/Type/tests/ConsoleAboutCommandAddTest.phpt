--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;

/**
 * `AboutCommand::add()` only stores data for the `about` command, and Laravel documents calling it in `boot()`.
 * The command's other methods stay CLI-only (#2691).
 */
final class PackageProvider extends ServiceProvider
{
    public function boot(): void
    {
        AboutCommand::add('My Package', fn(): array => ['Version' => '1.0.0']);
    }
}

final class PackageAboutCommand extends AboutCommand
{
    #[\Override]
    public function handle(): int
    {
        return 0;
    }
}

function run_about(AboutCommand $about): void
{
    $about->handle();
}
?>
--EXPECTF--
CliOnlyCall on line %d: The method Illuminate\Foundation\Console\AboutCommand::handle() only runs from the command line%s
