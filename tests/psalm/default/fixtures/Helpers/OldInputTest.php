<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Http\Request;

/**
 * A keyed read is `mixed`: flashed input holds JSON scalars and anything `withInput(array)` was
 * given, and a `Model` default resolves to an attribute of any cast type. `$default` is not
 * constrained, so an int, bool or object fallback is accepted.
 */
function test_old_keyed(Request $request): void
{
    $_ = old('name');
                                             

    $_ = old('qty', 1); \Psalm\Testing\assertType('mixed', $_);
                                             

    $_ = old('at', new \DateTimeImmutable()); \Psalm\Testing\assertType('mixed', $_);
                                             

    $_ = old('customer', new Customer()); \Psalm\Testing\assertType('mixed', $_);
                                             

    $_ = $request->old('name', 'anonymous'); \Psalm\Testing\assertType('mixed', $_);
                                              \Psalm\Testing\assertType('mixed', $_);
}

/**
 * Without a key: the whole input array (numeric field names become int keys), or `null` when the
 * request has no session.
 */
function test_old_without_key(Request $request): void
{
    $_ = old();
                                                                    

    $_ = $request->old(); \Psalm\Testing\assertType('array<array-key, mixed>|null', $_);
                                                                     \Psalm\Testing\assertType('array<array-key, mixed>|null', $_);
}

?>
