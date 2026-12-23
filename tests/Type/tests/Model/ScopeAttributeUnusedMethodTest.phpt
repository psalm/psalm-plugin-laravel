--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Regression fixture for psalm/psalm-plugin-laravel#874.
 *
 * Eloquent dispatches modern scopes through Builder::callNamedScope() / Builder::__call()
 * via reflection, so Psalm cannot link the `$builder->published()` call site back to the
 * model method declaration. IndirectMethodReferenceHandler records the call instead.
 *
 * `findUnusedCode` is off here, EmissionAppTest covers dead code.
 *
 * Private negative case is omitted: Psalm's ClassLikes::checkMethodReferences() skips
 * unused-method emission entirely for private methods on classes whose declaring class
 * has __call (see vendor/vimeo/psalm/src/Psalm/Internal/Codebase/ClassLikes.php:1994).
 * Eloquent\Model declares __call, so a private #[Scope] is structurally unflaggable.
 */
final class ScopeAttributeModel extends Model
{
    /** @param Builder<self> $query */
    #[Scope]
    public function publicPublished(Builder $query): void
    {
        $query->where('published_at', '<=', 'now');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function protectedArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }
}

new ScopeAttributeModel();
?>
--EXPECTF--
PublicModelScope on line %d: Eloquent #[Scope] method publicPublished() should be protected, not public: called statically (Model::publicPublished()) it is a runtime fatal.
