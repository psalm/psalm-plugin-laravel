<?php declare(strict_types=1);

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Config;
use function Psalm\Testing\assertType;

/** With `resolveConfigReturnTypes` unset, a package's config stays `mixed`: the app that uses the package sets the values. */
function package_config_types(Repository $config): void
{
    $_present = config('app.name');

    $_absent = config('package.optional', 60);
    assertType('mixed', $_present);

    $_repository = $config->get('app.name');
    assertType('mixed', $_absent);

    $_facade = Config::get('app.name');
    assertType('mixed', $_repository);
    assertType('mixed', $_facade);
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
