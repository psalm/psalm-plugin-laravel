<?php declare(strict_types=1);

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/808
 *
 * LazyCollection::make() declares its own $items param (not inherited from EnumeratesValues, since
 * it adds the closure-generator and self<...> forms), so it's widened directly in
 * stubs/common/Support/LazyCollection.phpstub. The closure-generator template binding comes from
 * Laravel's own docblock branch, kept as-is.
 */

use Illuminate\Support\LazyCollection;

$_noArgs = LazyCollection::make();
                                                                      

// Closure-generator form: TClosure is excluded from the resolver (CollectionInputTypeResolver), so
// this always defers to the native docblock's `(Closure(): Generator<...>)` branch, unaffected by
// the widening (no InvalidArgument either way). That branch doesn't fully bind TKey/TValue from a
// non-arrow Closure body today - pre-existing, unrelated to #808 - so this only pins "no
// regression", not full precision.
$_closure = LazyCollection::make(function () {
    yield 1;
    yield 2;
}); \Psalm\Testing\assertType('LazyCollection<never, never>', $_noArgs);
                                                                           

$_array = LazyCollection::make([1, 2]); \Psalm\Testing\assertType('LazyCollection<array-key, mixed>', $_closure);
                                                                       

$_string = LazyCollection::make('str'); \Psalm\Testing\assertType('LazyCollection<int<0, 1>, 1|2>', $_array);
                                                                  

$_null = LazyCollection::make(null); \Psalm\Testing\assertType('LazyCollection<0, \'str\'>', $_string);
                                                                    

$_int = LazyCollection::make(42); \Psalm\Testing\assertType('LazyCollection<never, never>', $_null);
                                                             \Psalm\Testing\assertType('LazyCollection<0, 42>', $_int);

?>
