<?php declare(strict_types=1);

// CWE-470: a relation name is called as a method on a new model before Laravel checks that the
// result is a Relation. A request-controlled name that is not a relation reaches Model::__call()
// and runs the Builder method of that name: `?include=truncate` empties the table (the shape of
// GHSA-5wcm-3v2w-8362, still reachable from application code on every Laravel version).
// One flow per relation-name parameter family, on every receiver form.

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;

final class RnComment extends Model
{
    /** @return BelongsTo<RnAuthor, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(RnAuthor::class);
    }

    /** @return MorphTo<Model, $this> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}

final class RnAuthor extends Model
{
    /** @return HasMany<RnComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(RnComment::class);
    }
}

function includes(Request $request): string
{
    return (string) $request->input('include');
}

/** @param Builder<RnAuthor> $query */
function eagerLoading(Request $request, Builder $query): void
{
    $query->with(explode(',', includes($request))); // error: TaintedCallable "Detected tainted text"
    $query->with('comments', includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->with([includes($request) => static fn (HasMany $q): HasMany => $q]); // error: TaintedCallable "Detected tainted text"
    $query->withOnly(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->getRelation(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->setEagerLoads([includes($request) => static fn (HasMany $q): HasMany => $q]); // error: TaintedCallable "Detected tainted text"
}

/** @param Builder<RnAuthor> $query */
function existenceQueries(Request $request, Builder $query): void
{
    $query->has(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->orHas(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->doesntHave(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->orDoesntHave(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->whereHas(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->orWhereHas(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->whereDoesntHave(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->orWhereDoesntHave(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->withWhereHas(includes($request)); // error: TaintedCallable "Detected tainted text"
}

/** @param Builder<RnAuthor> $query */
function relationWhereClauses(Request $request, Builder $query): void
{
    $query->whereRelation(includes($request), 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->orWhereRelation(includes($request), 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->withWhereRelation(includes($request), 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->whereDoesntHaveRelation(includes($request), 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->orWhereDoesntHaveRelation(includes($request), 'id', 1); // error: TaintedCallable "Detected tainted text"
}

/** @param Builder<RnComment> $query */
function morphQueries(Request $request, Builder $query, RnAuthor $author): void
{
    $query->hasMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->orHasMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->doesntHaveMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->orDoesntHaveMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->whereHasMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->orWhereHasMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->whereDoesntHaveMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->orWhereDoesntHaveMorph(includes($request), '*'); // error: TaintedCallable "Detected tainted text"
    $query->whereMorphRelation(includes($request), '*', 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->orWhereMorphRelation(includes($request), '*', 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->whereMorphDoesntHaveRelation(includes($request), '*', 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->orWhereMorphDoesntHaveRelation(includes($request), '*', 'id', 1); // error: TaintedCallable "Detected tainted text"
    $query->whereMorphedTo(includes($request), $author); // error: TaintedCallable "Detected tainted text"
    $query->whereNotMorphedTo(includes($request), $author); // error: TaintedCallable "Detected tainted text"
    $query->orWhereMorphedTo(includes($request), $author); // error: TaintedCallable "Detected tainted text"
    $query->orWhereNotMorphedTo(includes($request), $author); // error: TaintedCallable "Detected tainted text"
}

/** @param Builder<RnComment> $query */
function belongsToName(Request $request, Builder $query, RnAuthor $author): void
{
    $query->whereBelongsTo($author, includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->orWhereBelongsTo($author, includes($request)); // error: TaintedCallable "Detected tainted text"
}

/** @param Builder<RnAuthor> $query */
function aggregates(Request $request, Builder $query): void
{
    $query->withCount(includes($request)); // error: TaintedCallable "Detected tainted text"
    $query->withAggregate(includes($request), 'id', 'max'); // error: TaintedCallable "Detected tainted text"
    $query->withMax(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $query->withMin(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $query->withSum(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $query->withAvg(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $query->withExists(includes($request)); // error: TaintedCallable "Detected tainted text"
    // A literal array whose constraint closure the plugin types keeps the sink on its other entries.
    $query->withCount(['comments' => static fn ($q) => $q->where('id', 1), includes($request)]); // error: TaintedCallable "Detected tainted text"
}

function forwardedForms(Request $request, RnAuthor $author): void
{
    RnAuthor::with(includes($request)); // error: TaintedCallable "Detected tainted text"
    RnAuthor::whereHas(includes($request)); // error: TaintedCallable "Detected tainted text"
    $author->comments()->with(includes($request)); // error: TaintedCallable "Detected tainted text"
    RnAuthor::query()->whereHas('comments', static fn (Builder $q): Builder => $q->with(includes($request))); // error: TaintedCallable "Detected tainted text"
}

function modelLoading(Request $request, RnAuthor $author, RnComment $comment): void
{
    $author->load(includes($request)); // error: TaintedCallable "Detected tainted text"
    $author->loadMissing(includes($request)); // error: TaintedCallable "Detected tainted text"
    $author->loadCount(includes($request)); // error: TaintedCallable "Detected tainted text"
    $author->loadAggregate(includes($request), 'id', 'max'); // error: TaintedCallable "Detected tainted text"
    $author->loadMax(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $author->loadMin(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $author->loadSum(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $author->loadAvg(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $author->loadExists(includes($request)); // error: TaintedCallable "Detected tainted text"
    $author->loadSum(['comments' => static fn ($q) => $q->where('id', 1), includes($request)], 'id'); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorph(includes($request), []); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorph('commentable', [RnAuthor::class => [includes($request)]]); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorphCount('commentable', [RnAuthor::class => [includes($request)]]); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorphAggregate('commentable', [RnAuthor::class => [includes($request)]], 'id', 'max'); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorphMax('commentable', [RnAuthor::class => [includes($request)]], 'id'); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorphMin('commentable', [RnAuthor::class => [includes($request)]], 'id'); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorphSum('commentable', [RnAuthor::class => [includes($request)]], 'id'); // error: TaintedCallable "Detected tainted text"
    $comment->loadMorphAvg('commentable', [RnAuthor::class => [includes($request)]], 'id'); // error: TaintedCallable "Detected tainted text"
    $author->through(includes($request)); // error: TaintedCallable "Detected tainted text"
    $author->fresh(includes($request)); // error: TaintedCallable "Detected tainted text"
}

/**
 * @param Collection<int, RnAuthor> $authors
 * @param Collection<int, RnComment> $comments
 */
function collectionLoading(Request $request, Collection $authors, Collection $comments): void
{
    $authors->load(includes($request)); // error: TaintedCallable "Detected tainted text"
    $authors->loadMissing(includes($request)); // error: TaintedCallable "Detected tainted text"
    $authors->loadCount(includes($request)); // error: TaintedCallable "Detected tainted text"
    $authors->loadAggregate(includes($request), 'id', 'max'); // error: TaintedCallable "Detected tainted text"
    $authors->loadMax(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $authors->loadMin(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $authors->loadSum(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $authors->loadAvg(includes($request), 'id'); // error: TaintedCallable "Detected tainted text"
    $authors->loadExists(includes($request)); // error: TaintedCallable "Detected tainted text"
    $comments->loadMorph(includes($request), []); // error: TaintedCallable "Detected tainted text"
    $comments->loadMorph('commentable', [RnAuthor::class => [includes($request)]]); // error: TaintedCallable "Detected tainted text"
    $comments->loadMorphCount('commentable', [RnAuthor::class => [includes($request)]]); // error: TaintedCallable "Detected tainted text"
    $authors->fresh(includes($request)); // error: TaintedCallable "Detected tainted text"
}
?>
