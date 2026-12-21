--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
if (version_compare(\Composer\InstalledVersions::getVersion('vimeo/psalm'), '7.46.0', '>=')) {
    echo 'skip Psalm 7.46 reports this as IncompatibleTypeParameters';
}
--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection;

function contains_object_on_empty_eloquent_collection(): bool
{
    $customers = new Collection();

    return $customers->contains(new \stdClass());
}
--EXPECTF--
InvalidArgument on line %d: Argument 1 of Illuminate\Database\Eloquent\Collection::contains expects callable[impure](never, never):bool|int|string, but stdClass provided
