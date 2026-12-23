<?php
// psalm-tester: requires laravel/framework >=13.8.0
declare(strict_types=1);

// Laravel 13.8.0+ types the orderBy() direction as 'asc'|'desc'|\SortDirection (the PHP
// 8.6 enum). The stubs/13.8.0/ override adopts that literal verbatim and keeps the SQL
// taint sink on $column.

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

function test_order_by(): void {
    // both string literals are accepted
    $_asc = Customer::query()->orderBy('name', 'asc');
                                                            

    $_desc = Customer::query()->orderBy('name', 'desc'); \Psalm\Testing\assertType('Builder<Customer>', $_asc);
                                                             

    // the new PHP 8.6 enum is accepted
    $_enum = Customer::query()->orderBy('name', \SortDirection::Ascending); \Psalm\Testing\assertType('Builder<Customer>', $_desc);
                                                             

    // From 13.8 the canonical non-lowercase form is the enum, so uppercase string literals
    // are rejected (use \SortDirection or lowercase). The common stub still tolerates these
    // on Laravel 12–13.7, which have no enum to canonicalize with.
    Customer::query()->orderBy('name', 'DESC'); \Psalm\Testing\assertType('Builder<Customer>', $_enum); // error: InvalidArgument "Argument 2 of Illuminate\Database\Query\Builder::orderBy expects 'asc'|'desc'|SortDirection, but 'DESC' provided"
}
?>
