--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
if (version_compare(\Composer\InstalledVersions::getVersion('vimeo/psalm'), '7.46.0', '<')) {
    echo 'skip Psalm 7.45 reports this as InvalidArgument';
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
IncompatibleTypeParameters on line %d: Type stdClass should be a subtype of Illuminate\Database\Eloquent\Model
