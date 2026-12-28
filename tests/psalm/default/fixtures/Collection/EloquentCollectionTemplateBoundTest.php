<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/**
 * @template TKey of array-key
 * @template TModel of Customer
 * @extends EloquentCollection<TKey, TModel>
 */
final class BoundCustomerCollection extends EloquentCollection {}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
final class BoundBag extends Collection {}

/** @param EloquentCollection<string, Customer> $customers */
function eloquent_groups(EloquentCollection $customers): void
{
    $_split = $customers->split(2);

    $_splitIn = $customers->splitIn(2);
    assertType('EloquentCollection<int, EloquentCollection<string, Customer>>', $_split);

    $_sliding = $customers->sliding(2);
    assertType('EloquentCollection<int, EloquentCollection<string, Customer>>', $_splitIn);
    assertType('Collection<int, EloquentCollection<string, Customer>>', $_sliding);
}

/** @param BoundCustomerCollection<int, Customer> $customers */
function user_subclass_groups(BoundCustomerCollection $customers): void
{
    $_split = $customers->split(2);

    $_splitIn = $customers->splitIn(2);
    assertType('EloquentCollection<int, BoundCustomerCollection<int, Customer>>', $_split);

    $_sliding = $customers->sliding(2);
    assertType('EloquentCollection<int, BoundCustomerCollection<int, Customer>>', $_splitIn);
    assertType('Collection<int, BoundCustomerCollection<int, Customer>>', $_sliding);
}

/** @param EloquentCollection<int, Customer> $customers */
function non_model_results_widen(EloquentCollection $customers): void
{
    $_groups = $customers->mapToGroups(static fn (Customer $c): array => ['a' => $c->exists]);

    $_flat = $customers->flatMap(static fn (Customer $c): array => [$c->exists]);
    assertType('Collection<\'a\', Collection<int, bool>>', $_groups);

    $_into = $customers->mapInto(\ArrayObject::class);
    assertType('Collection<int, bool>', $_flat);
    assertType('Collection<int, ArrayObject>', $_into);
}

/** @param list<int> $ids */
function takes_ids(array $ids): int
{
    return \count($ids);
}

/**
 * A mixed value is not narrowed to `Model|mixed`, which an argument check rejects as InvalidArgument.
 *
 * @param EloquentCollection<int, Customer> $customers
 */
function mixed_results_stay_mixed(EloquentCollection $customers, \stdClass $config): void
{
    $_flat = $customers->flatMap(static fn (Customer $_c): array => [$config->id]);
    $_ids = $_flat->unique()->values()->all();
    assertType('Collection<int, mixed>', $_flat);
    $_count = takes_ids($_ids); // error: MixedArgumentTypeCoercion "Argument 1 of takes_ids expects list<int>, but parent type list<mixed> provided"
    assertType('list<mixed>', $_ids);

    $_map = $customers->map(static fn (Customer $_c): mixed => $config->id);

    $_keyed = $customers->mapWithKeys(static fn (Customer $_c): array => ['a' => $config->id]);
    assertType('Collection<int, mixed>', $_map);

    $_groups = $customers->mapToGroups(static fn (Customer $_c): array => ['a' => $config->id]);
    assertType('Collection<\'a\', mixed>', $_keyed);
    assertType('Collection<\'a\', Collection<int, mixed>>', $_groups);
}

/** @param EloquentCollection<int, Customer> $customers */
function model_results_stay_eloquent(EloquentCollection $customers): void
{
    $groups = $customers->mapToGroups(static fn (Customer $c): array => ['a' => $c]);
    foreach ($groups as $group) {
        $group->load('vehicles');
    }
    assertType('Collection<\'a\', EloquentCollection<int, Customer>>', $groups);

    $_flat = $customers->flatMap(static fn (Customer $c): array => [$c]);
    assertType('Collection<int, Customer>', $_flat);
}

/**
 * Collections without the model bound keep Laravel's own return type.
 *
 * @param BoundBag<int, string> $bag
 * @param LazyCollection<int, Customer> $lazy
 */
function other_collections_keep_static(BoundBag $bag, LazyCollection $lazy): void
{
    $_split = $bag->split(2);

    $_splitIn = $bag->splitIn(2);
    assertType('BoundBag<int, BoundBag<int, string>>', $_split);

    $_sliding = $bag->sliding(2);
    assertType('BoundBag<int, BoundBag<int, string>>', $_splitIn);

    $_flat = $lazy->flatMap(static fn (Customer $c): array => [$c->exists]);
    assertType('BoundBag<int, BoundBag<int, string>>', $_sliding);
    assertType('LazyCollection<int, bool>', $_flat);
}
?>
