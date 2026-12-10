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

    /**
     * `self` in a trait names the trait in method storage; the call must see the using class.
     *
     * @return MorphTo<self, $this>
     */
    public function selfThroughTrait(): MorphTo
    {
        $relation = $this->morphTo();
        /** @psalm-check-type-exact $relation = MorphTo<Reaction, Reaction&static> */

        return $relation;
    }
}

/** `parent::morphTo()` is not the relation this override declares: it keeps the stub type and its `static`. */
class Overrider extends Model
{
    /** @return MorphTo<Model, static> */
    #[\Override]
    public function morphTo(mixed $name = null, mixed $type = null, mixed $id = null, mixed $ownerKey = null)
    {
        return parent::morphTo($name, $type, $id, $ownerKey);
    }
}

/** A final model has no subclass, so a declared `static` must collapse to the class. */
final class FinalReaction extends Model
{
    /** @return MorphTo<static, self> */
    public function ownStatic(): MorphTo
    {
        $relation = $this->morphTo();
        /** @psalm-check-type-exact $relation = MorphTo<FinalReaction, FinalReaction> */

        return $relation;
    }

    /** @return MorphTo<static, $this> */
    public function viaThis(): MorphTo
    {
        return $this->morphTo();
    }
}

/** A final method cannot be overridden, so a declared `static` collapses to the class even in a non-final model. */
class FinalMethodReaction extends Model
{
    /** @return MorphTo<static, $this> */
    final public function viaFinalMethod(): MorphTo
    {
        return $this->morphTo();
    }
}

/** A trait alias of morphTo() is not the written `morphTo` call: it keeps the stub type. */
class AliasedReaction extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasRelationships {
        morphTo as alternate;
    }

    /** @return MorphTo<Comment, self> */
    public function viaAlias(): MorphTo
    {
        $relation = $this->alternate();
        /** @psalm-check-type-exact $relation = MorphTo<Model, AliasedReaction&static> */
        $this->setRelation('alias', $relation->getRelated());

        return $this->morphTo();
    }
}

/**
 * @psalm-type CommentMorph = MorphTo<Comment, Reaction>
 */
class MorphAliases
{
}

/**
 * An imported alias is unresolved in method storage: only expanding the whole declaration sees its MorphTo.
 *
 * @psalm-import-type CommentMorph from MorphAliases
 */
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

    /** @return MorphTo<static, self> */
    public function narrowedThisIsNotTheModel(): MorphTo
    {
        if ($this instanceof HasTitle) {
            $relation = $this->morphTo();
            /** @psalm-check-type-exact $relation = MorphTo<Reaction&static, Reaction&static> */

            return $relation;
        }

        return $this->morphTo();
    }

    /**
     * Psalm 6 has no use-site variance projections: it parses `contravariant Comment` as plain `Comment`, so the
     * declared related side applies (Psalm 7 keeps the stub's MorphTo<Model, static> for a projection).
     *
     * @return MorphTo<contravariant Comment, self>
     */
    public function projected(): MorphTo
    {
        $relation = $this->morphTo();
        /** @psalm-check-type-exact $relation = MorphTo<Comment, Reaction&static> */

        return $relation;
    }

    /** @return MorphTo<Comment|Article, self> */
    public function viaStatic(): MorphTo
    {
        return static::morphTo();
    }

    /** @return CommentMorph */
    public function viaTypeAlias(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Comment, self> */
    public function closureKeepsStubType(): MorphTo
    {
        $closure = function (): MorphTo {
            $relation = $this->morphTo('other');
            /** @psalm-check-type-exact $relation = MorphTo<Model, Reaction&static> */

            return $relation;
        };
        $fromArrow = (fn() => $this->morphTo('other'))();
        /** @psalm-check-type-exact $fromArrow = MorphTo<Model, Reaction&static> */
        $this->setRelation('arrow', $fromArrow->getRelated());
        $closure();

        return $this->morphTo();
    }

    /** @return MorphTo<Comment, self> */
    public function otherReceiverKeepsStubType(Article $article): MorphTo
    {
        $relation = $article->morphTo();
        /** @psalm-check-type-exact $relation = MorphTo<Model, Article&static> */
        $this->setRelation('other', $relation->getRelated());

        return $this->morphTo();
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

?>
--EXPECTF--
