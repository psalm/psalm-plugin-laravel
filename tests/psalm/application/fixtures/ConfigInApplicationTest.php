<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

/** With `resolveConfigReturnTypes` unset, an application's config is typed. The package counterpart is PackageBoot/ConfigValueTest.php. */
function application_config(): void
{
    $_name = config('app.name');
    assertType('string', $_name);
}
?>
