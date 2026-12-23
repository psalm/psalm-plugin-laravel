<?php declare(strict_types=1);

use App\Models\CollectionGroupingModel;
use App\Models\Customer;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

/**
 * Handlers that narrow a call's return type must bind arguments by parameter, not by written
 * position: PHP lets named arguments appear in any order, so written position 0 is not always the
 * first parameter. Each function pairs a reordered named call with its positional twin.
 */

function env_default_written_first(): void
{
    $_named = env(default: 5, key: 'FOO');

    $_noDefault = env(key: 'FOO');
    assertType('5|string', $_named);
    assertType('string|null', $_noDefault);
}

function cache_key_written_second(): void
{
    $_set = cache(default: 1, key: ['a' => 1]);

    // `$key` is null: Laravel returns the manager, which the handler must not mistake for a write
    $_manager = cache(default: ['a' => 1]);
    assertType('bool', $_set);
    assertType('mixed', $_manager);
}

/** @param non-empty-list<string> $args */
function spread_arguments_are_never_bound(array $args): void
{
    // A spread may fill any parameter: `cache(...$args)` can be a get, not a set
    $_cache = cache(...$args);

    $_env = env(...$args);
    assertType('mixed', $_cache);
    assertType('mixed', $_env);
}

/**
 * @param array{a: int, b: string} $array
 * @param array<array-key, mixed> $defaults
 */
function arr_get_with_spread(array $array, array $defaults): void
{
    // The spread may supply the default, which widens the type: the shape cannot be narrowed
    $_spread = Arr::get($array, 'a', ...$defaults);
    assertType('mixed', $_spread);
}

/** @param array{a: int, b: string} $array */
function arr_get_reordered(array $array): void
{
    $_named = Arr::get(key: 'a', array: $array);

    $_withDefault = Arr::get(default: 'x', key: 'b', array: $array);
    assertType('int', $_named);
    assertType('string', $_withDefault);
}

/** @param list<Customer> $customers */
function arr_pluck_reordered(array $customers): void
{
    $_named = Arr::pluck(value: 'id', array: $customers);

    $_withKey = Arr::pluck(key: 'id', value: 'email_verified_at', array: $customers);
    assertType('list<string>', $_named);
    assertType('array<string, \\Carbon\\CarbonInterface|null>', $_withKey);
}

/** @param Collection<string, CollectionGroupingModel> $items */
function group_by_reordered(Collection $items): void
{
    $_named = $items->groupBy(preserveKeys: true, groupBy: 'foreign_id');

    $_positional = $items->groupBy('foreign_id', true);
    assertType('Collection<int, Collection<string, CollectionGroupingModel>>', $_named);
    assertType('Collection<int, Collection<string, CollectionGroupingModel>>', $_positional);
}

/** @param Collection<int, Customer> $customers */
function collection_pluck_reordered(Collection $customers): void
{
    $_positional = $customers->pluck('email_verified_at', 'id');
    $_named = $customers->pluck(key: 'id', value: 'email_verified_at');
    assertType('Collection<string, \\Carbon\\CarbonInterface|null>', $_positional);
    assertType('Collection<string, \\Carbon\\CarbonInterface|null>', $_named);
}

/** @param Collection<string, CollectionGroupingModel> $items */
function key_by_named(Collection $items): void
{
    $_named = $items->keyBy(keyBy: 'foreign_id');
    $_positional = $items->keyBy('foreign_id');
    assertType('Collection<int, CollectionGroupingModel>', $_named);
    assertType('Collection<int, CollectionGroupingModel>', $_positional);
}

function builder_pluck_reordered(): void
{
    $_named = Customer::query()->pluck(key: 'id', column: 'email_verified_at');
    $_positional = Customer::query()->pluck('email_verified_at', 'id');
    assertType('\\Illuminate\\Support\\Collection<string, \\Carbon\\CarbonInterface|null>', $_named);
    assertType('\\Illuminate\\Support\\Collection<string, \\Carbon\\CarbonInterface|null>', $_positional);
}
?>
