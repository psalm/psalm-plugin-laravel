<?php
// psalm-tester: requires laravel/framework >=13.20.0
declare(strict_types=1);

use App\Models\Customer;

/**
 * Model::__call() forwards incrementEachQuietly()/decrementEachQuietly() from Laravel 13.20.0.
 * They run without events, so unlike incrementEach() they never return false (#1670).
 */

function test_increment_each_quietly(Customer $customer): void
{
    $_result = $customer->incrementEachQuietly(['login_count' => 1, 'view_count' => 5]);
                                                  \Psalm\Testing\assertType('int', $_result);
}

function test_decrement_each_quietly(Customer $customer): void
{
    $_result = $customer->decrementEachQuietly(['login_count' => 1], ['last_login' => now()]);
                                                  \Psalm\Testing\assertType('int', $_result);
}
?>
