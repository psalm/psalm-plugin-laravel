--FILE--
<?php declare(strict_types=1);

use App\Collections\CollectionGroupingCollection;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TModel of Customer
 * @extends EloquentCollection<TKey, TModel>
 */
final class NestedGroupsCustomerCollection extends EloquentCollection {}

final class NestedGroupsHolder
{
    public ?EloquentCollection $groups = null;
}

/** @param EloquentCollection<int, Customer> $customers */
function next_call_on_groups(EloquentCollection $customers): void
{
    $_callback = $customers->groupBy(static fn(Customer $c): string => $c->getTable())->sortKeys();
    /** @psalm-check-type-exact $_callback = EloquentCollection<string, EloquentCollection<int, Customer>&static>&static */

    $_column = $customers->groupBy('type')->each(static function (EloquentCollection $group): void {
        echo $group->count();
    });
    /** @psalm-check-type-exact $_column = EloquentCollection<array-key, EloquentCollection<int, Customer>&static>&static */

    $_filtered = $customers->groupBy('type', preserveKeys: true)
        ->filter(static fn(EloquentCollection $group): bool => $group->isNotEmpty())
        ->sortBy(static fn(EloquentCollection $group): int => $group->count());
    /** @psalm-check-type-exact $_filtered = EloquentCollection<array-key, EloquentCollection<int, Customer>&static>&static */

    $_nested = $customers->groupBy(['type', 'city'])->sortKeys();
    /** @psalm-check-type-exact $_nested = Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, Customer>>>&static */
}

/** @param NestedGroupsCustomerCollection<int, Customer> $customers */
function next_call_on_groups_of_a_subclass(NestedGroupsCustomerCollection $customers): void
{
    $_callback = $customers->groupBy(static fn(Customer $c): string => $c->getTable())->sortKeys();
    /** @psalm-check-type-exact $_callback = NestedGroupsCustomerCollection<string, NestedGroupsCustomerCollection<int, Customer>> */

    $_column = $customers->groupBy('type')->sortKeys();
    /** @psalm-check-type-exact $_column = NestedGroupsCustomerCollection<array-key, NestedGroupsCustomerCollection<int, Customer>> */
}

function next_call_on_groups_of_a_subclass_without_templates(CollectionGroupingCollection $items): void
{
    $items->groupBy('foreign_id')->each(static function ($_group): void {
        /** @psalm-check-type-exact $_group = CollectionGroupingCollection */
    });
}

/** @param EloquentCollection<int, Customer> $customers */
function groups_as_native_return(EloquentCollection $customers): EloquentCollection
{
    return $customers->groupBy('type');
}

/**
 * Psalm 6 keeps `&static` in what `groupBy()` returns, so a declared type of plain groups is still rejected.
 *
 * @param EloquentCollection<int, Customer> $customers
 * @return EloquentCollection<array-key, EloquentCollection<int, Customer>>
 */
function groups_as_docblock_return(EloquentCollection $customers): EloquentCollection
{
    return $customers->groupBy('type');
}

/** @param EloquentCollection<array-key, EloquentCollection<int, Customer>> $groups */
function takes_groups(EloquentCollection $groups): int
{
    return $groups->count();
}

/** @param EloquentCollection<int, Customer> $customers */
function groups_as_property_and_argument(EloquentCollection $customers, NestedGroupsHolder $holder): int
{
    $holder->groups = $customers->groupBy('type');

    return takes_groups($customers->groupBy('type'));
}

/**
 * Known limitation: Psalm fills a parameter without type arguments with `TModel = Model`.
 *
 * @param EloquentCollection<int, Customer> $customers
 */
function groups_as_bare_argument(EloquentCollection $customers): int
{
    return takes_bare_collection($customers->groupBy('type'));
}

function takes_bare_collection(EloquentCollection $collection): int
{
    return $collection->count();
}

// Still reported: only an Eloquent collection of Eloquent collections is what Laravel builds.

/** @param EloquentCollection<int, string> $strings */
function collection_of_strings(EloquentCollection $strings): void
{
    echo $strings->count();
}

/** @param Builder<EloquentCollection<int, Customer>> $builder */
function builder_of_collections(Builder $builder): void
{
    echo $builder->count();
}

/** @param EloquentCollection<EloquentCollection<int, Customer>, Customer> $keyed */
function collection_as_key(EloquentCollection $keyed): void
{
    echo $keyed->count();
}

/** @param EloquentCollection<int, EloquentCollection<int, Customer>|Collection<int, Customer>> $mixedGroups */
function union_of_groups(EloquentCollection $mixedGroups): void
{
    echo $mixedGroups->count();
}

/**
 * The name sorts before `Illuminate`, so the late-static group comes first in the reported union.
 *
 * @template TKey of array-key
 * @template TModel of Customer
 * @extends EloquentCollection<TKey, TModel>
 */
class CustomerGroupsCollection extends EloquentCollection
{
    /** @param EloquentCollection<int, static<int, Customer>|Collection<int, Customer>> $mixedGroups */
    public function unionWithLateStaticGroup(EloquentCollection $mixedGroups): int
    {
        return $mixedGroups->count();
    }
}
?>
--EXPECTF--
InvalidReturnType on line %d: The declared return type 'Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>>' for groups_as_docblock_return is incorrect, got 'Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>&static>&static'
InvalidReturnStatement on line %d: The inferred type 'Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>&static>&static' does not match the declared return type 'Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>>' for groups_as_docblock_return
InvalidArgument on line %d: Argument 1 of takes_groups expects Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>>, but Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>&static>&static provided
InvalidArgument on line %d: Argument 1 of takes_bare_collection expects Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Model>, but Illuminate\Database\Eloquent\Collection<array-key, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>&static>&static provided
InvalidTemplateParam on line %d: Extended template param TModel of Illuminate\Database\Eloquent\Collection<int, string> expects type Illuminate\Database\Eloquent\Model, type string given
InvalidTemplateParam on line %d: Extended template param TModel of Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>> expects type Illuminate\Database\Eloquent\Model, type Illuminate\Database\Eloquent\Collection<int, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TKey of Illuminate\Database\Eloquent\Collection<Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>, App\Models\Customer> expects type array-key, type Illuminate\Database\Eloquent\Collection<int, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TModel of Illuminate\Database\Eloquent\Collection<int, Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>|Illuminate\Support\Collection<int, App\Models\Customer>> expects type Illuminate\Database\Eloquent\Model, type Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>|Illuminate\Support\Collection<int, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TModel of Illuminate\Database\Eloquent\Collection<int, CustomerGroupsCollection<int, App\Models\Customer>&static|Illuminate\Support\Collection<int, App\Models\Customer>> expects type Illuminate\Database\Eloquent\Model, type CustomerGroupsCollection<int, App\Models\Customer>&static|Illuminate\Support\Collection<int, App\Models\Customer> given
