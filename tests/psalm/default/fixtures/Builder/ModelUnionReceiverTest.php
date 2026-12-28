<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox\ModelUnionReceiver;

use App\Models\Customer;
use App\Models\DirectScopeModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use function Psalm\Testing\assertType;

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

    $_collectionSum = $items->sum('length');
    assertType('\\Illuminate\\Support\\Collection<array-key, mixed>', $_pluck);

    $_builderSum = $query->sum('length');
    assertType('float|int', $_collectionSum);

    $_relationSum = $relation->sum('length');
    assertType('float|int|numeric-string', $_builderSum);
    assertType('float|int|numeric-string', $_relationSum);
}

/** @param \Illuminate\Support\Collection<int, Post|null> $items */
function test_nullable_model_still_narrows(\Illuminate\Support\Collection $items): void
{
    $_max = $items->max('length');
    assertType('int|null', $_max);
}

/** @param Builder<Post|Video> $query */
function test_trait_builder_method_keeps_the_union(Builder $query): void
{
    $_trashed = $query->withTrashed();
    assertType('Builder<Post|Video>', $_trashed);
}

/** @param Builder<Customer|DirectScopeModel> $query */
function test_scope_keeps_the_union(Builder $query): void
{
    $_active = $query->active();
    assertType('Builder<Customer|DirectScopeModel>', $_active);
}
?>
