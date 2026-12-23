<?php declare(strict_types=1);

/** With `resolveConfigReturnTypes` unset, an application's config is typed. The package counterpart is PackageBoot/ConfigValueTest.phpt. */
function application_config(): void
{
    $_name = config('app.name');
                                                   \Psalm\Testing\assertType('string', $_name);
}
?>
