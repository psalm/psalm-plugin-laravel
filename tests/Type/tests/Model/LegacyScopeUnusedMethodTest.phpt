--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Regression fixture for the legacy follow-up of psalm/psalm-plugin-laravel#874.
 *
 * Eloquent dispatches `$builder->active()` through `Model::callNamedScope()` which calls
 * `$this->{'scope'.ucfirst($scope)}(...)` (see vendor/laravel/framework/.../Model.php:1981).
 * Psalm cannot link the call site back to `scopeActive()`, so IndirectMethodReferenceHandler
 * records the public and protected variants Eloquent can dispatch as called.
 *
 * Same caveats as the modern #[Scope] sibling test:
 *  - `findUnusedCode` is off here, EmissionAppTest covers dead code.
 *  - Private negative case is structurally unflaggable in Psalm 7: ClassLikes.php:1994 skips
 *    unused-method emission on private methods of classes with __call, and Model declares __call.
 *
 * This fixture emits NOTHING: legacy `scopeXxx()` scopes are Laravel's documented `public` idiom, so
 * PublicScopeAccessorVisibilityHandler deliberately ignores the public `scopeActive()`.
 */
final class LegacyScopeModel extends Model
{
    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    protected function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }
}

new LegacyScopeModel();
?>
--EXPECTF--
