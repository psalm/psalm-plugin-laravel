--FILE--
<?php declare(strict_types=1);

// Dedicated sub-namespace: psalm-tester batches every .phpt into one analysis, so the fixture
// class names must not collide with the other Relation tests.
namespace Tests\Psalm\LaravelPlugin\Sandbox\MorphToDeclared;

use App\Contracts\HasTitle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Comment extends Model
{
}

class Article extends Model
{
}

trait ReactsToTitleables
{
    /** @return MorphTo<Model&HasTitle, $this> */
    public function titleableThroughTrait(): MorphTo
    {
        return $this->morphTo();
    }
}

class Reaction extends Model
{
    use ReactsToTitleables;

    /** @return MorphTo<Comment|Article, self> */
    public function union(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Model&HasTitle, $this> */
    public function intersection(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Comment, self> */
    public function chained(): MorphTo
    {
        return $this->morphTo()->withDefault();
    }

    /** @return MorphTo<Comment|Article, self> */
    public function chainedThroughTheBuilder(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    /** @return MorphTo<Comment, self> */
    public function assigned(): MorphTo
    {
        $relation = $this->morphTo();
        /** @psalm-check-type-exact $relation = MorphTo<Comment, Reaction&static> */

        return $relation;
    }

    /** No declared generic: the stub's MorphTo<Model, static> stays. */
    public function nativeOnly(): MorphTo
    {
        return $this->morphTo();
    }

    /** Not a MorphTo declaration: the stub's MorphTo<Model, static> stays. */
    public function undeclaredLocal(): Model
    {
        $relation = $this->morphTo();
        /** @psalm-check-type-exact $relation = MorphTo<Model, Reaction&static> */
        return $relation->getRelated();
    }
}

function test_union_related_is_declared(Reaction $reaction): void
{
    $related = $reaction->union()->getRelated();
    /** @psalm-check-type-exact $related = Article|Comment */
    $related->getKey();
}

function test_intersection_related_is_declared(Reaction $reaction): string
{
    $related = $reaction->intersection()->getRelated();
    /** @psalm-check-type-exact $related = Model&HasTitle */
    return $related->title();
}

function test_trait_intersection_related_is_declared(Reaction $reaction): string
{
    $related = $reaction->titleableThroughTrait()->getRelated();
    /** @psalm-check-type-exact $related = Model&HasTitle */
    return $related->title();
}

function test_native_only_related_stays_model(Reaction $reaction): string
{
    $related = $reaction->nativeOnly()->getRelated();
    /** @psalm-check-type-exact $related = Model */
    return $related->getKeyName();
}

?>
--EXPECTF--
