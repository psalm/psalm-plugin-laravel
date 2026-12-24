--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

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
    /** @psalm-check-type-exact $_split = Collection<int, EloquentCollection<string, Customer>&static> */

    $_splitIn = $customers->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = Collection<int, EloquentCollection<string, Customer>&static> */

    $_sliding = $customers->sliding(2);
    /** @psalm-check-type-exact $_sliding = Collection<int, EloquentCollection<string, Customer>&static> */
}

/**
 * A method the plugin's stub adds does not reach user subclasses (vimeo/psalm#12158), and Psalm 6 cannot take the
 * `TValue is Model` conditional that 4.x puts on Support\Collection, so Laravel's nested `static` stays.
 *
 * @param BoundCustomerCollection<int, Customer> $customers
 */
function user_subclass_groups(BoundCustomerCollection $customers): void
{
    $_split = $customers->split(2);
    /** @psalm-check-type-exact $_split = BoundCustomerCollection<int, BoundCustomerCollection<int, Customer>> */

    $_splitIn = $customers->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = BoundCustomerCollection<int, BoundCustomerCollection<int, Customer>> */

    $_sliding = $customers->sliding(2);
    /** @psalm-check-type-exact $_sliding = BoundCustomerCollection<int, BoundCustomerCollection<int, Customer>> */
}

/** @param EloquentCollection<int, Customer> $customers */
function non_model_results_widen(EloquentCollection $customers): void
{
    $_groups = $customers->mapToGroups(static fn (Customer $c): array => ['a' => $c->exists]);
    /** @psalm-check-type-exact $_groups = Collection<'a', Collection<int, bool>> */

    $_flat = $customers->flatMap(static fn (Customer $c): array => [$c->exists]);
    /** @psalm-check-type-exact $_flat = Collection<int, bool> */

    $_into = $customers->mapInto(\ArrayObject::class);
    /** @psalm-check-type-exact $_into = Collection<int, ArrayObject> */
}

/** @param list<int> $ids */
function takes_ids(array $ids): int
{
    return \count($ids);
}

/**
 * A mixed value is not narrowed to `Model|mixed`, which an argument check rejects as InvalidArgument. On Psalm 6 this
 * holds for `flatMap()` only: `map()`, `mapWithKeys()` and `mapToGroups()` still give both branches of `V is Model`.
 *
 * @param EloquentCollection<int, Customer> $customers
 */
function mixed_results_stay_mixed(EloquentCollection $customers, \stdClass $config): void
{
    $_flat = $customers->flatMap(static fn (Customer $_c): array => [$config->id]);
    /** @psalm-check-type-exact $_flat = Collection<int, mixed> */
    $_ids = $_flat->unique()->values()->all();
    /** @psalm-check-type-exact $_ids = list<mixed> */
    $_count = takes_ids($_ids);
}

/** @param EloquentCollection<int, Customer> $customers */
function model_results_stay_eloquent(EloquentCollection $customers): void
{
    $groups = $customers->mapToGroups(static fn (Customer $c): array => ['a' => $c]);
    /** @psalm-check-type-exact $groups = Collection<'a', EloquentCollection<int, Customer>> */
    foreach ($groups as $group) {
        $group->load('vehicles');
    }

    $_flat = $customers->flatMap(static fn (Customer $c): array => [$c]);
    /** @psalm-check-type-exact $_flat = Collection<int, Customer> */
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
    /** @psalm-check-type-exact $_split = BoundBag<int, BoundBag<int, string>> */

    $_splitIn = $bag->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = BoundBag<int, BoundBag<int, string>> */

    $_sliding = $bag->sliding(2);
    /** @psalm-check-type-exact $_sliding = BoundBag<int, BoundBag<int, string>> */

    $_flat = $lazy->flatMap(static fn (Customer $c): array => [$c->exists]);
    /** @psalm-check-type-exact $_flat = LazyCollection<int, bool>&static */
}
?>
--EXPECTF--
InvalidTemplateParam on line %d: Extended template param TModel of BoundCustomerCollection<int, BoundCustomerCollection<int, App\Models\Customer>> expects type App\Models\Customer, type BoundCustomerCollection<int, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TModel of BoundCustomerCollection<int, BoundCustomerCollection<int, App\Models\Customer>> expects type App\Models\Customer, type BoundCustomerCollection<int, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TModel of BoundCustomerCollection<int, BoundCustomerCollection<int, App\Models\Customer>> expects type App\Models\Customer, type BoundCustomerCollection<int, App\Models\Customer> given
MixedArgumentTypeCoercion on line %d: Argument 1 of takes_ids expects list<int>, but parent type list<mixed> provided
