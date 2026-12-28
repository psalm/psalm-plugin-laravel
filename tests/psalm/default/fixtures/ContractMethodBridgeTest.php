<?php declare(strict_types=1);

namespace App;

use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use function Psalm\Testing\assertType;

/**
 * Concrete-only Application methods resolve on contract-typed receivers without
 * UndefinedInterfaceMethod (181), with return types and params preserved.
 * Command::$laravel / ServiceProvider::$app / a contract param are all typed on
 * the Contracts\Foundation\Application interface, which declares none of these.
 * #1108.
 */
class DatabasePrune extends Command
{
    /** @var string */
    protected $signature = 'db:prune';

    public function handle(): int
    {
        // Command::$laravel is the contract.
        $_isProduction = $this->laravel->isProduction();

        $_isLocal = $this->laravel->isLocal();
        assertType('bool', $_isProduction);

        $_path = $this->laravel->environmentPath();
        assertType('bool', $_isLocal);
        assertType('string', $_path);

        return 0;
    }
}

class PruneServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // ServiceProvider::$app is the contract.
        $_isProduction = $this->app->isProduction();

        $_file = $this->app->environmentFile();
        assertType('bool', $_isProduction);

        // Param-carrying methods keep their signature (no arg-count false positives).
        $this->app->useEnvironmentPath('/var/www');
        assertType('string', $_file);
        $this->app->detectEnvironment(static fn(): string => 'production');
    }
}

function on_contract_receiver(Application $app): string
{
    $env = $app->detectEnvironment(static fn(): string => 'local');

    $filePath = $app->environmentFilePath();
    assertType('string', $env);

    // Fluent `@return $this` survives the bridge: chain instead of pinning the
    // version-dependent `&static` intersection.
    $chained = $app->loadEnvironmentFrom('.env.testing')->isProduction();
    assertType('string', $filePath);

    $app->useEnvironmentPath('/srv/app');
    assertType('bool', $chained);
    $app->afterLoadingEnvironment(static function (): void {});

    // Generality: every public concrete-only method is bridged, not a fixed list.
    // path() is concrete-only too (#1130's out-of-scope sibling) and resolves here;
    // not pinned because the plugin's path helpers narrow it to the resolved path.
    $appPath = $app->path('routes');

    return $env . $filePath . $appPath . ($chained ? '' : '');
}
?>
