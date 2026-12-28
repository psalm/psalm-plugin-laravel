<?php declare(strict_types=1);

use App\Models\Customer;
use function Psalm\Testing\assertType;

/**
 * Model::increment() and decrement() are protected in Laravel's source but
 * explicitly forwarded as public via Model::__call(). The plugin redeclares
 * them as public in the Model stub so external callers don't get errors.
 *
 * increment()/decrement() return false when an `updating` listener cancels the update;
 * the quiet variants run without events and always return int (#1670).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/512
 */

function test_increment(Customer $customer): void
{
    $_result = $customer->increment('login_count');
    assertType('false|int', $_result);
}

function test_decrement(Customer $customer): void
{
    $_result = $customer->decrement('login_count');
    assertType('false|int', $_result);
}

function test_increment_with_amount(Customer $customer): void
{
    $_result = $customer->increment('login_count', 5);
    assertType('false|int', $_result);
}

function test_increment_with_extra(Customer $customer): void
{
    $_result = $customer->increment('login_count', 1, ['last_login' => now()]);
    assertType('false|int', $_result);
}

function test_increment_quietly(Customer $customer): void
{
    $_result = $customer->incrementQuietly('login_count');
    assertType('int', $_result);
}

function test_decrement_quietly(Customer $customer): void
{
    $_result = $customer->decrementQuietly('login_count');
    assertType('int', $_result);
}
?>
