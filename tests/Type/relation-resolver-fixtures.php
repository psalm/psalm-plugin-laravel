<?php

declare(strict_types=1);

/**
 * Loaded via the `autoloader` attribute in tests/psalm/default-psalm-with-optin-custom-issues/psalm.xml. Registers the relation
 * resolvers that UndefinedModelRelationResolverTest.php expects the rule to recognize, standing in for
 * what a real Laravel app does in `AppServiceProvider::boot()` (#2487).
 *
 * Kept apart from macro-fixtures.php: that autoloader also installs global `Relation::morphMap()` entries
 * and macros, which every fixture sharing the opt-in config would then see.
 */

\App\Models\Customer::resolveRelationUsing(
    'activeVehicles',
    static fn(\App\Models\Customer $customer) => $customer->hasMany(\App\Models\Vehicle::class),
);

// On a final subclass only: a receiver typed as its parent may be that subclass at runtime.
\App\Models\BaseCollectionCustomer::resolveRelationUsing(
    'vipVehicles',
    static fn(\App\Models\BaseCollectionCustomer $customer) => $customer->hasMany(\App\Models\Vehicle::class),
);
