--FILE--
<?php declare(strict_types=1);

use App\Models\CollectionGroupingModel;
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
    /** @psalm-check-type-exact $_split = Collection<int, EloquentCollection<string, Customer>> */

    $_splitIn = $customers->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = Collection<int, EloquentCollection<string, Customer>> */

    $_sliding = $customers->sliding(2);
    /** @psalm-check-type-exact $_sliding = Collection<int, EloquentCollection<string, Customer>> */
}

/** @param BoundCustomerCollection<int, Customer> $customers */
function user_subclass_groups(BoundCustomerCollection $customers): void
{
    $_split = $customers->split(2);
    /** @psalm-check-type-exact $_split = Collection<int, BoundCustomerCollection<int, Customer>> */

    $_splitIn = $customers->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = Collection<int, BoundCustomerCollection<int, Customer>> */

    $_sliding = $customers->sliding(2);
    /** @psalm-check-type-exact $_sliding = Collection<int, BoundCustomerCollection<int, Customer>> */
}

/**
 * The outer collection holds groups, not models: the next call on it must not break `TModel of Model`.
 *
 * @param EloquentCollection<string, Customer> $customers
 * @param EloquentCollection<int, CollectionGroupingModel> $items
 * @param list<string> $columns
 */
function eloquent_group_by(EloquentCollection $customers, EloquentCollection $items, array $columns, string $column, bool $flag, \stdClass $config): void
{
    $grouped = $customers->groupBy(static fn (Customer $c): string => $c->getTable());
    /** @psalm-check-type-exact $grouped = Collection<string, EloquentCollection<int, Customer>> */

    foreach ($grouped->sortKeys() as $_table => $group) {
        /** @psalm-check-type-exact $_table = string */
        /** @psalm-check-type-exact $group = EloquentCollection<int, Customer> */
        $group->load('vehicles');
    }

    $_sorted = $customers->groupBy(static fn (Customer $c): int => (int) $c->exists)
        ->sortBy(static fn (EloquentCollection $group): int => $group->count())
        ->filter(static fn (EloquentCollection $group): bool => $group->isNotEmpty());
    /** @psalm-check-type-exact $_sorted = Collection<0|1, EloquentCollection<int, Customer>> */

    $_dynamic = $customers->groupBy($column);
    /** @psalm-check-type-exact $_dynamic = Collection<array-key, EloquentCollection<int, Customer>> */

    CollectionGroupingModel::query()->get(['id', 'label'])->groupBy('label')->each(
        static function (EloquentCollection $_group, int|string $_label): void {
            /** @psalm-check-type-exact $_group = EloquentCollection<int, CollectionGroupingModel> */
        },
    );

    $_mixedKey = $customers->groupBy(static fn (Customer $_c): mixed => $config->id);
    /** @psalm-check-type-exact $_mixedKey = Collection<array-key, EloquentCollection<int, Customer>> */

    $_preserved = $customers->groupBy(static fn (Customer $c): string => $c->getTable(), preserveKeys: true);
    /** @psalm-check-type-exact $_preserved = Collection<string, EloquentCollection<string, Customer>> */

    $_preservedColumn = $customers->groupBy('unknown_column', preserveKeys: true);
    /** @psalm-check-type-exact $_preservedColumn = Collection<array-key, EloquentCollection<string, Customer>> */

    $_maybePreserved = $customers->groupBy(static fn (Customer $c): string => $c->getTable(), $flag);
    /** @psalm-check-type-exact $_maybePreserved = Collection<string, EloquentCollection<int|string, Customer>> */

    $_nested = $items->groupBy(['foreign_id', 'label'])->sortKeys();
    /** @psalm-check-type-exact $_nested = Collection<int, Collection<array-key, EloquentCollection<int, CollectionGroupingModel>>> */

    $_unknownDepth = $customers->groupBy($columns, true)->sortKeys();
    /** @psalm-check-type-exact $_unknownDepth = Collection<array-key, Collection<array-key, mixed>> */

    $_proxied = $items->groupBy->foreign_id->sortKeys();
    /** @psalm-check-type-exact $_proxied = Collection<int, EloquentCollection<int, CollectionGroupingModel>> */
}

/**
 * @param BoundCustomerCollection<string, Customer> $customers
 * @param BoundBag<string, string> $bag
 * @param BoundBag<string, Customer> $modelBag
 * @param list<string> $columns
 * @param Collection<string, mixed> $mixed
 */
function subclass_group_by(BoundCustomerCollection $customers, BoundBag $bag, BoundBag $modelBag, Collection $mixed, array $columns): void
{
    $_closure = $customers->groupBy(static fn (Customer $c): string => $c->getTable())->sortKeys();
    /** @psalm-check-type-exact $_closure = Collection<string, BoundCustomerCollection<int, Customer>> */

    $_column = $customers->groupBy('unknown_column')->sortKeys();
    /** @psalm-check-type-exact $_column = Collection<array-key, BoundCustomerCollection<int, Customer>> */

    $_nested = $customers->groupBy(['unknown_column', 'other_column'], true)->sortKeys();
    /** @psalm-check-type-exact $_nested = Collection<array-key, Collection<array-key, BoundCustomerCollection<string, Customer>>> */

    $_preserved = $customers->groupBy(static fn (Customer $c): string => $c->getTable(), true)->sortKeys();
    /** @psalm-check-type-exact $_preserved = Collection<string, BoundCustomerCollection<string, Customer>> */

    $_unknownDepth = $customers->groupBy($columns)->sortKeys();
    /** @psalm-check-type-exact $_unknownDepth = Collection<array-key, Collection<array-key, mixed>> */

    $_bag = $bag->groupBy(static fn (string $s): string => $s);
    /** @psalm-check-type-exact $_bag = BoundBag<string, BoundBag<int, string>> */

    $_bagColumn = $bag->groupBy('column');
    /** @psalm-check-type-exact $_bagColumn = BoundBag<array-key, BoundBag<int, string>> */

    $_modelBag = $modelBag->groupBy(static fn (Customer $c): string => $c->getTable());
    /** @psalm-check-type-exact $_modelBag = BoundBag<string, BoundBag<int, Customer>> */

    $_mixed = $mixed->groupBy(static fn (mixed $value): string => \gettype($value));
    /** @psalm-check-type-exact $_mixed = Collection<string, Collection<int, mixed>> */
}

/**
 * @param EloquentCollection<string, Customer> $customers
 * @param BoundCustomerCollection<string, Customer> $bound
 * @param BoundBag<string, Customer> $bag
 * @param list<int> $ids
 */
function cross_join(EloquentCollection $customers, BoundCustomerCollection $bound, BoundBag $bag, array $ids): void
{
    $_eloquent = $customers->crossJoin($ids)->sortKeys();
    /** @psalm-check-type-exact $_eloquent = Collection<int, array<int, Customer|int>> */

    $_lists = $customers->crossJoin($ids, new Collection(['a' => true]))->sortKeys();
    /** @psalm-check-type-exact $_lists = Collection<int, array<int, Customer|int|true>> */

    $_bound = $bound->crossJoin($ids)->sortKeys();
    /** @psalm-check-type-exact $_bound = Collection<int, array<int, Customer|int>> */

    $_bag = $bag->crossJoin($ids);
    /** @psalm-check-type-exact $_bag = BoundBag<int, array<int, Customer|int>> */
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
 * A mixed value is not narrowed to `Model|mixed`, which an argument check rejects as InvalidArgument.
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

    $_map = $customers->map(static fn (Customer $_c): mixed => $config->id);
    /** @psalm-check-type-exact $_map = Collection<int, mixed> */

    $_keyed = $customers->mapWithKeys(static fn (Customer $_c): array => ['a' => $config->id]);
    /** @psalm-check-type-exact $_keyed = Collection<'a', mixed> */

    $_groups = $customers->mapToGroups(static fn (Customer $_c): array => ['a' => $config->id]);
    /** @psalm-check-type-exact $_groups = Collection<'a', Collection<int, mixed>> */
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
    /** @psalm-check-type-exact $_flat = LazyCollection<int, bool> */
}
?>
--EXPECTF--
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Database\Eloquent\Collection::groupBy expects %s, but parent type %s provided
MixedArgumentTypeCoercion on line %d: Argument 1 of takes_ids expects list<int>, but parent type list<mixed> provided
