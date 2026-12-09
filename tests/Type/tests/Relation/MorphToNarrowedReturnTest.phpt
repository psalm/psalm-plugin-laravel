--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/913
 *
 * morphTo() sub-case of #913: a bare `return $this->morphTo();` must stay `MorphTo`, not collapse to
 * `mixed`. `plain()` (native return only) keeps the stub's `MorphTo<Model, static>`; `commentable()`
 * narrows the related type (MorphTo<Image|Video, self>), which the call satisfies by taking the related side
 * from the method's own declaration, because the morph map is selected at runtime (see
 * MorphToDeclaredRelatedModelTest). Psalm 7 resolves the stub's old `$this` template arg to the same type as
 * `static`, so the stub spelling is not observable here.
 */
class Image extends Model
{
}

class Video extends Model
{
}

class Comment extends Model
{
    /** Native only: the handler declines and the stub type satisfies the bare return. */
    public function plain(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Image|Video, self> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}

?>
--EXPECTF--
