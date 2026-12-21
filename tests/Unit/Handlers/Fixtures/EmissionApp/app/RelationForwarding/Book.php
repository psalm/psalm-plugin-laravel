<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RelationReturnFixture\Publisher;

final class Book extends Model
{
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class)->withoutGlobalScopes();
    }

    public function directPublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function publisherWithCaseMacro(): BelongsTo
    {
        return $this->belongsTo(Publisher::class)->WithoutGlobalScopes();
    }

    public function withScopeArguments(): BelongsTo
    {
        return $this->belongsTo(Publisher::class)->withoutGlobalScopes([]);
    }

    public function withNamedFactoryArgument(): BelongsTo
    {
        return $this->belongsTo(related: Publisher::class)->withoutGlobalScopes();
    }

    public function withSpecialClassName(): BelongsTo
    {
        return $this->belongsTo(self::class)->withoutGlobalScopes();
    }

    public function withFirstClassCallable(): BelongsTo
    {
        return $this->belongsTo(Publisher::class)->withoutGlobalScopes(...);
    }

    public function withNullableReturn(): ?BelongsTo
    {
        return $this->belongsTo(Publisher::class)->withoutGlobalScopes();
    }

    public function withDelegatedReceiver(): BelongsTo
    {
        return $this->directPublisher()->withoutGlobalScopes();
    }

    public function withPrelude(): BelongsTo
    {
        BelongsTo::macro('withoutGlobalScopes', fn() => $this->directPublisher());

        return $this->belongsTo(Publisher::class)->withoutGlobalScopes();
    }

    public function withCustomBuilder(): BelongsTo
    {
        return $this->belongsTo(CustomPublisher::class)->withoutGlobalScopes();
    }

    public function withCustomQuery(): BelongsTo
    {
        return $this->belongsTo(QueryOverridePublisher::class)->withoutGlobalScopes();
    }

    public function withBootHook(): BelongsTo
    {
        return $this->belongsTo(BootHookPublisher::class)->withoutGlobalScopes();
    }

    public function withBootOverride(): BelongsTo
    {
        return $this->belongsTo(BootOverridePublisher::class)->withoutGlobalScopes();
    }

    public function withConventionalBoot(): BelongsTo
    {
        return $this->belongsTo(ConventionalBootPublisher::class)->withoutGlobalScopes();
    }
}

/** @return BelongsTo<Publisher, Book> */
function checkForwardedRelation(Book $book): BelongsTo
{
    $publisher = $book->publisher();
    /** @psalm-trace $publisher */
    return $publisher;
}
