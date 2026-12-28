--FILE--
<?php declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;

/**
 * The plugin marks commands, migrations and seeders CLI-only for their output alone, so CliOnlyCall is reported
 * only for code the user marked (#2691).
 */
final class SyncCommand extends Command
{
    private bool $dryRun = false;

    public function dryRun(): void
    {
        $this->dryRun = true;
    }

    /** @psalm-cli-only */
    public static function userMarkedMethod(): void {}

    public function handle(): void
    {
        userMarkedFunction();
    }

    #[\Override]
    public function getHelp(): string
    {
        return $this->dryRun ? 'Dry run.' : 'Syncs.';
    }
}

final class TenantMigration extends Migration
{
    #[\Override]
    public function getConnection(): ?string
    {
        return 'tenant';
    }
}

final class DemoSeeder extends Seeder
{
    public function run(): void {}
}

/** @psalm-cli-only */
function userMarkedFunction(): void {}

/** @psalm-cli-only */
class MarkedCommand extends Command
{
    public function __construct()
    {
        parent::__construct();
    }

    public function own(): void {}
}

final class MarkedChildCommand extends MarkedCommand {}

class SetupCommand extends Command
{
    /** @psalm-cli-only */
    public function __construct()
    {
        parent::__construct();
    }
}

final class TenantSetupCommand extends SetupCommand {}

final class PackageProvider extends ServiceProvider
{
    public function boot(): void
    {
        AboutCommand::add('My Package', fn(): array => ['Version' => '1.0.0']);
        FreshCommand::prohibit($this->app->isProduction());

        $command = new SyncCommand();
        $command->dryRun();
    }
}

function seed_on_request(): void
{
    (new DemoSeeder())->run();
}

function calls_of_user_marked_code(MarkedChildCommand $child): void
{
    userMarkedFunction();
    SyncCommand::userMarkedMethod();
    new MarkedCommand();
    new MarkedChildCommand();
    $child->own();
    new SetupCommand();
    new TenantSetupCommand();
}

return new class extends Migration {
    public function up(): void {}
};
?>
--EXPECTF--
CliOnlyCall on line %d: The function userMarkedFunction() only runs from the command line%s
CliOnlyCall on line %d: The method SyncCommand::userMarkedMethod() only runs from the command line%s
CliOnlyCall on line %d: The class MarkedCommand only runs from the command line%s
CliOnlyCall on line %d: The method MarkedChildCommand::__construct() only runs from the command line%s
CliOnlyCall on line %d: The method MarkedChildCommand::own() only runs from the command line%s
CliOnlyCall on line %d: The method SetupCommand::__construct() only runs from the command line%s
CliOnlyCall on line %d: The method TenantSetupCommand::__construct() only runs from the command line%s
