<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Models\Customer;
use function Psalm\Testing\assertType;

/**
 * `getOriginal('key')` is what `$model->key` reads, or null when the key was never loaded. The
 * harness has no migrations, so column and cast types are covered by the EmissionApp scenario.
 */

/**
 * `@property` wins, as on a read.
 */
function test_property_type(Customer $customer): void
{
    $read = $customer->id;
    assertType('string', $read);
    $original = $customer->getOriginal('id');
    assertType('string|null', $original);

    $nullable = $customer->getOriginal('email_verified_at');
    assertType('\\Carbon\\CarbonInterface|null', $nullable);
}

/**
 * Attribute-style and legacy accessors.
 */
function test_accessor_type(Customer $customer): void
{
    $read = $customer->first_name;
    assertType('string', $read);
    $original = $customer->getOriginal('first_name');
    assertType('string|null', $original);

    $legacy = $customer->getOriginal('first_name_using_legacy_accessor');
    assertType('non-empty-string|null', $legacy);
}

/**
 * Not provable from the key: stays mixed.
 *
 * @psalm-suppress MixedAssignment
 */
function test_declines(Customer $customer, string $key): void
{
    $default = $customer->getOriginal('id', 'fallback');
    assertType('mixed', $default);
    $variable = $customer->getOriginal($key);
    assertType('mixed', $variable);
    $dotted = $customer->getOriginal('options.theme');
    assertType('mixed', $dotted);
    $falsy = $customer->getOriginal('0');
    assertType('mixed', $falsy);
    $unknown = $customer->getOriginal('no_such_attribute');
    assertType('mixed', $unknown);
    $relation = $customer->getOriginal('vehicles');
    assertType('mixed', $relation);
    $aggregate = $customer->getOriginal('vehicles_exists');
    assertType('mixed', $aggregate);
    // `getOriginal()` reads a fresh instance without the query-time aggregate casts, so a user
    // `@property` on an aggregate name describes the read, not the snapshot.
    $documented = $customer->getOriginal('vehicles_count');
    assertType('mixed', $documented);
}

/**
 * No key: the whole array.
 */
function test_no_key(Customer $customer): void
{
    $all = $customer->getOriginal();
    assertType('array<string, mixed>', $all);
}
?>
