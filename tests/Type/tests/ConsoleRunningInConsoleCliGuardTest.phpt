--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;

/** @psalm-cli-only */
function sync_all(): void {}

/**
 * `runningInConsole()` asserts the SAPI is `cli` (or `phpdbg`), so Psalm accepts it as a guard for
 * `@psalm-cli-only` calls (#2299). `ServiceProvider::$app` is typed with the contract.
 */
final class GuardedProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            sync_all();
        }
    }
}

function guarded_by_concrete_application(Application $app): void
{
    if ($app->runningInConsole()) {
        sync_all();
    }
}

function guarded_by_facade(): void
{
    if (App::runningInConsole()) {
        sync_all();
    }
}

function unguarded(): void
{
    sync_all();
}

function the_else_branch_is_not_a_guard(Application $app): void
{
    if (!$app->runningInConsole()) {
        sync_all();
    }
}
?>
--EXPECTF--
CliOnlyCall on line %d: %s
CliOnlyCall on line %d: %s
