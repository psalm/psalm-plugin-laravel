--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;

final class SyncCommand extends \Illuminate\Console\Command
{
    public static function syncAll(): void {}
}

/**
 * `runningInConsole()` asserts the SAPI is `cli` (or `phpdbg`), so Psalm accepts it as a guard for
 * `@psalm-cli-only` calls (#2299). `ServiceProvider::$app` is typed with the contract.
 */
final class GuardedProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            SyncCommand::syncAll();
        }
    }
}

function guarded_by_concrete_application(Application $app): void
{
    if ($app->runningInConsole()) {
        SyncCommand::syncAll();
    }
}

function guarded_by_facade(): void
{
    if (App::runningInConsole()) {
        SyncCommand::syncAll();
    }
}

function unguarded(): void
{
    SyncCommand::syncAll();
}

function the_else_branch_is_not_a_guard(Application $app): void
{
    if (!$app->runningInConsole()) {
        SyncCommand::syncAll();
    }
}
?>
--EXPECTF--
CliOnlyCall on line %d: %s
CliOnlyCall on line %d: %s
