--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/913
 *
 * morphTo() sub-case of #913. morphTo() used to be stubbed MorphTo<Model, $this>, and the `$this`
 * template arg collapsed the whole return to `mixed` even on a bare `return $this->morphTo();`.
 * The `$this` -> `static` stub fix clears that collapse. A method narrowing the related type
 * (MorphTo<Image|Video, self>) is satisfied too: the concrete morph target is resolved at runtime
 * through the morph map, so the call takes the related side from the method's own declaration
 * (see MorphToDeclaredRelatedModelTest).
 */
class Image extends Model
{
}

class Video extends Model
{
}

class Comment extends Model
{
    /** @return MorphTo<Image|Video, self> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}

?>
--EXPECTF--
