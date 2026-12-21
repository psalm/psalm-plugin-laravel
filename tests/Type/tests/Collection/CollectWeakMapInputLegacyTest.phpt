--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
if (version_compare(\Composer\InstalledVersions::getVersion('vimeo/psalm'), '7.46.0', '>=')) {
    echo 'skip Psalm 7.46 resolves the inferred template placeholders';
}
--FILE--
<?php declare(strict_types=1);

$_weakMap = collect(new \WeakMap());
/** @psalm-trace $_weakMap */;
--EXPECTF--
Trace on line %d: $_weakMap: Illuminate\Support\Collection<`_%d:`_%d:object, `_%d:`_%d:mixed>
