<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/** @param EloquentCollection<int, Customer> $customers */
function eloquent_find_or_fail_arms(EloquentCollection $customers): void
{
    $_one = $customers->findOrFail(5);
                                                   

    $_many = $customers->findOrFail([1, 2]); \Psalm\Testing\assertType('Customer', $_one);
                                                                             

    $_byModel = $customers->findOrFail(new Customer()); \Psalm\Testing\assertType('EloquentCollection<int, Customer>', $_many);
                                                        \Psalm\Testing\assertType('Customer', $_byModel);
}

/** @param EloquentCollection<string, Customer> $customers */
function eloquent_pad_zip_flip(EloquentCollection $customers): void
{
    $_padded = $customers->pad(5, 'x');
                                                                                                     

    // array_map() pads the shorter side with null, and lengths are unknown statically.
    $_zipped = $customers->zip(['a', 'b']); \Psalm\Testing\assertType('Illuminate\\Support\\Collection<int|string, Customer|\'x\'>', $_padded);
                                                                                                                                           

    $_flipped = $customers->flip(); \Psalm\Testing\assertType('Illuminate\\Support\\Collection<int, Illuminate\\Support\\Collection<int, \'a\'|\'b\'|Customer|null>>', $_zipped);
                                                                                                \Psalm\Testing\assertType('Illuminate\\Support\\Collection<array-key, string>', $_flipped);
}

/** @param EloquentCollection<string, Customer> $customers */
function eloquent_model_keys(EloquentCollection $customers): void
{
    $_keys = $customers->modelKeys();
                                                                     \Psalm\Testing\assertType('array<string, array-key>', $_keys);
}
