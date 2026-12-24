--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.15.0');
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Models\Customer;

/**
 * `getOriginal('key')` is what `$model->key` reads, or null when the key was never loaded. The
 * harness has no migrations, so column and cast types are covered by the EmissionApp scenario.
 */

/**
 * `@property` wins, as on a read.
 *
 * @psalm-suppress UnusedVariable
 */
function test_property_type(Customer $customer): void
{
    /** @psalm-check-type-exact $read = string */
    $read = $customer->id;
    /** @psalm-check-type-exact $original = string|null */
    $original = $customer->getOriginal('id');

    /** @psalm-check-type-exact $nullable = \Carbon\CarbonInterface|null */
    $nullable = $customer->getOriginal('email_verified_at');
}

/**
 * Attribute-style and legacy accessors.
 *
 * @psalm-suppress UnusedVariable
 */
function test_accessor_type(Customer $customer): void
{
    /** @psalm-check-type-exact $read = string */
    $read = $customer->first_name;
    /** @psalm-check-type-exact $original = string|null */
    $original = $customer->getOriginal('first_name');

    /** @psalm-check-type-exact $legacy = non-empty-string|null */
    $legacy = $customer->getOriginal('first_name_using_legacy_accessor');
}

/**
 * Not provable from the key: stays mixed.
 *
 * @psalm-suppress UnusedVariable
 * @psalm-suppress MixedAssignment
 */
function test_declines(Customer $customer, string $key): void
{
    /** @psalm-check-type-exact $default = mixed */
    $default = $customer->getOriginal('id', 'fallback');
    /** @psalm-check-type-exact $variable = mixed */
    $variable = $customer->getOriginal($key);
    /** @psalm-check-type-exact $dotted = mixed */
    $dotted = $customer->getOriginal('options.theme');
    /** @psalm-check-type-exact $falsy = mixed */
    $falsy = $customer->getOriginal('0');
    /** @psalm-check-type-exact $unknown = mixed */
    $unknown = $customer->getOriginal('no_such_attribute');
    /** @psalm-check-type-exact $relation = mixed */
    $relation = $customer->getOriginal('vehicles');
    /** @psalm-check-type-exact $aggregate = mixed */
    $aggregate = $customer->getOriginal('vehicles_exists');
    // `getOriginal()` reads a fresh instance without the query-time aggregate casts, so a user
    // `@property` on an aggregate name describes the read, not the snapshot.
    /** @psalm-check-type-exact $documented = mixed */
    $documented = $customer->getOriginal('vehicles_count');
}

/**
 * No key: the whole array.
 *
 * @psalm-suppress UnusedVariable
 */
function test_no_key(Customer $customer): void
{
    /** @psalm-check-type-exact $all = array<string, mixed> */
    $all = $customer->getOriginal();
}
?>
--EXPECTF--
