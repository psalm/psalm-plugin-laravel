--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Config;

/** With `resolveConfigReturnTypes` unset, a package's config stays `mixed`: the app that uses the package sets the values. */
function package_config_types(Repository $config): void
{
    $_present = config('app.name');
    /** @psalm-check-type-exact $_present = mixed */

    $_absent = config('package.optional', 60);
    /** @psalm-check-type-exact $_absent = mixed */

    $_repository = $config->get('app.name');
    /** @psalm-check-type-exact $_repository = mixed */

    $_facade = Config::get('app.name');
    /** @psalm-check-type-exact $_facade = mixed */
}

function package_config_usage(): int
{
    if (config('package.routes') === false || empty(config('app.name'))) {
        return 0;
    }

    $_name = config('app.name') ?? config('package.name') ?? 'package';
    $_debug = (bool) config('app.debug');

    return (int) config('session.lifetime');
}
?>
--EXPECTF--
