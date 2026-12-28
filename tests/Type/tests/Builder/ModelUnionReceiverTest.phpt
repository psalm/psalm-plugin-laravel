--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox\ModelUnionReceiver;

use App\Models\Customer;
use App\Models\DirectScopeModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property int $length */
final class Post extends Model
{
    use SoftDeletes;
}

/** @property string $length */
final class Video extends Model
{
    use SoftDeletes;
}

/** @property float $length */
final class Comment extends Model
{
}

/**
 * A column of a model union is not the first model's column, nor the declaring model's.
 *
 * @param Collection<int, Post|Video> $items
 * @param Builder<Post|Video> $query
 * @param MorphTo<Post|Video, Comment> $relation
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2694
 */
function test_columns_decline(Collection $items, Builder $query, MorphTo $relation): void
{
    $_pluck = $items->pluck('length');
    /** @psalm-check-type-exact $_pluck = \Illuminate\Support\Collection<array-key, mixed> */

    $_collectionSum = $items->sum('length');
    /** @psalm-check-type-exact $_collectionSum = float|int */

    $_builderSum = $query->sum('length');
    /** @psalm-check-type-exact $_builderSum = float|int|numeric-string */

    $_relationSum = $relation->sum('length');
    /** @psalm-check-type-exact $_relationSum = float|int|numeric-string */
}

/** @param \Illuminate\Support\Collection<int, Post|null> $items */
function test_nullable_model_still_narrows(\Illuminate\Support\Collection $items): void
{
    $_max = $items->max('length');
    /** @psalm-check-type-exact $_max = int|null */
}

/** @param Builder<Post|Video> $query */
function test_trait_builder_method_keeps_the_union(Builder $query): void
{
    $_trashed = $query->withTrashed();
    /** @psalm-check-type-exact $_trashed = Builder<Post|Video> */
}

/** @param Builder<Customer|DirectScopeModel> $query */
function test_scope_keeps_the_union(Builder $query): void
{
    $_active = $query->active();
    /** @psalm-check-type-exact $_active = Builder<Customer|DirectScopeModel> */
}
?>
--EXPECTF--
