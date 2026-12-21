--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
if (version_compare(\Composer\InstalledVersions::getVersion('vimeo/psalm'), '7.46.0', '<')) {
    echo 'skip Psalm 7.45 retains template placeholders in the inferred type';
}
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;

$_weakMap = collect(new \WeakMap());
/** @psalm-check-type-exact $_weakMap = Collection<object, mixed> */;
--EXPECTF--
