<?php declare(strict_types=1);

use App\Builders\ArtistBuilder;
use App\Builders\FavoriteableBuilder;
use App\Models\Artist;
use Illuminate\Database\Eloquent\Model;

/**
 * Issue #1216 — custom builder SUBCLASS methods lost through a fluent chain.
 *
 * Artist opts into a two-level custom builder (ArtistBuilder extends FavoriteableBuilder<Artist>
 * extends Builder) via #[UseEloquentBuilder]. The abstract parent declares `accessible(): static`
 * (native `static`, no docblock). BuilderNativeStaticReturnTypeHandler rewrites that native
 * return into the docblock `@return static` form so the chain keeps the concrete ArtistBuilder.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1216
 */

/** Crux: `accessible(): static` keeps the concrete ArtistBuilder, not the abstract parent. */
function step1_accessible(): void
{
    $_a = Artist::query()->accessible();
                                                       \Psalm\Testing\assertType('ArtistBuilder', $_a);
}

/** Symptom regression: a PUBLIC subclass method at the end of the chain resolves (no UndefinedMagicMethod). */
function step2_subclass_method(): void
{
    $_r = Artist::query()
        ->accessible()
        ->when(true, static fn (ArtistBuilder $q): ArtistBuilder => $q)
        ->withPublicRating();
                                                       \Psalm\Testing\assertType('ArtistBuilder', $_r);
}

/**
 * Guard: calling the native-static method on the declaring generic builder itself preserves the
 * receiver's template argument (does not reset it to the base Model bound).
 *
 * @param FavoriteableBuilder<Artist> $b
 */
function guard_declaring_generic_receiver(FavoriteableBuilder $b): void
{
    $_g = $b->accessible();
                                                                     \Psalm\Testing\assertType('FavoriteableBuilder<Artist>', $_g);
}

/** Guard: a nullable native `?static` return keeps its null atom while the static atom rewrites. */
function guard_nullable_native_static(): void
{
    $_n = Artist::query()->accessibleOrNull();
                                                            \Psalm\Testing\assertType('ArtistBuilder|null', $_n);
}

/** Guard: a native `: self` return is NEVER rewritten to `static` — it stays the declaring parent. */
function guard_self_not_rewritten(): void
{
    $_s = Artist::query()->notLateStaticBound();
                                                                    \Psalm\Testing\assertType('FavoriteableBuilder<Model>', $_s);
}
?>
