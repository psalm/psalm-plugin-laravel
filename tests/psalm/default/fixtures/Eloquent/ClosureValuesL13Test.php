<?php
// psalm-tester: requires laravel/framework >=13.5.0
declare(strict_types=1);

// Laravel 13.5.0+ accepts a deferred-value closure for the $values argument of
// firstOrNew()/updateOrCreate(). The stubs/13.5.0/ overrides widen $values to
// (\Closure(): array<string, mixed>)|array<string, mixed>; this test asserts the
// closure form is accepted (no ArgumentTypeCoercion) AND that the model/template/
// pivot metadata still resolves through each override's copied class header.

use App\Models\Customer;
use App\Models\Part;
use App\Models\Shop;
use App\Models\WorkOrder;

// Eloquent\Builder
function test_builder(): void {
    $_arr = Customer::query()->firstOrNew(['email' => 'a@b.c'], ['name' => 'x']);
                                                   

    $_closure = Customer::query()->firstOrNew(['email' => 'a@b.c'], fn(): array => ['name' => 'x']); \Psalm\Testing\assertType('Customer', $_arr);
                                                       

    $_upd = Customer::query()->updateOrCreate(['email' => 'a@b.c'], fn(): array => ['name' => 'x']); \Psalm\Testing\assertType('Customer', $_closure);
                                                    \Psalm\Testing\assertType('Customer', $_upd);
}

// HasOneOrMany (via HasMany)
function test_has_many(Shop $shop): void {
    $_new = $shop->workOrders()->firstOrNew(['shop_id' => 1], fn(): array => ['status' => 'open']);
                                                    

    $_upd = $shop->workOrders()->updateOrCreate(['shop_id' => 1], fn(): array => ['status' => 'open']); \Psalm\Testing\assertType('WorkOrder', $_new);
                                                     \Psalm\Testing\assertType('WorkOrder', $_upd);
}

// BelongsToMany
function test_belongs_to_many(Shop $shop): void {
    $_new = $shop->parts()->firstOrNew(['name' => 'bolt'], fn(): array => ['price' => 1]);
                                               

    // updateOrCreate() returns a pivot-carrying model only for an already attached row, so `pivot` is optional.
    $_upd = $shop->parts()->updateOrCreate(['name' => 'bolt'], fn(): array => ['price' => 1]); \Psalm\Testing\assertType('Part', $_new);
                                                                                                              \Psalm\Testing\assertType('Part&object{pivot?: \\Illuminate\\Database\\Eloquent\\Relations\\Pivot}', $_upd);
}
?>
