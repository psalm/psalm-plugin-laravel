<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class AnyModel extends Model {}

// Properties not in the $proxies list fall through to __get() which returns mixed.
// If stubs accidentally added @property-read for all properties, these assertions would fail.
/** @param Collection<int, stdClass> $collection */
function testUndefinedProxyOnCollection(Collection $collection): void
{
                                                        
    $_nonexistent = $collection->nonexistent; \Psalm\Testing\assertType('mixed', $_nonexistent);
}

/** @param LazyCollection<int, stdClass> $lazy */
function testUndefinedProxyOnLazyCollection(LazyCollection $lazy): void
{
                                                        
    $_nonexistent = $lazy->nonexistent; \Psalm\Testing\assertType('mixed', $_nonexistent);
}

/** @param EloquentCollection<int, AnyModel> $eloquent */
function testUndefinedProxyOnEloquentCollection(EloquentCollection $eloquent): void
{
                                                        
    $_nonexistent = $eloquent->nonexistent; \Psalm\Testing\assertType('mixed', $_nonexistent);
}
?>
