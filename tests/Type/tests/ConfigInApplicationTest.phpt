--ARGS--
--no-progress --no-diff --config=./tests/Type/app/psalm.xml
--FILE--
<?php declare(strict_types=1);

/** With `resolveConfigReturnTypes` unset, an application's config is typed. The package counterpart is PackageBoot/ConfigValueTest.phpt. */
function application_config(): void
{
    $_name = config('app.name');
    /** @psalm-check-type-exact $_name = string */
}
?>
--EXPECTF--
