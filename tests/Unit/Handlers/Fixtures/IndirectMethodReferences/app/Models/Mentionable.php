<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Scopes that an interface declares and a model implements (#2665). */
interface Mentions
{
    /** @param Builder<Mention> $query */
    #[Scope]
    public function mentioning(Builder $query): void;

    /** @param Builder<Mention> $query */
    public function scopeMentionedLately(Builder $query): void;

    public function mentionOrdinary(): void;

    public function getMentionLabelAttribute(): string;
}

/** The model implements it without `#[Scope]`: Laravel reads the attribute on the model only. */
interface AttributedMentions
{
    /** @param Builder<Mention> $query */
    #[Scope]
    public function unattributedMentions(Builder $query): void;
}

/** Only the child of the model that implements the scope declares the interface. */
interface ArchivesMentions
{
    /** @param Builder<MentionBase> $query */
    #[Scope]
    public function archivedMentions(Builder $query): void;
}

/** No model implements it. */
interface UnimplementedMentions
{
    /** @param Builder<Model> $query */
    #[Scope]
    public function unimplementedMentions(Builder $query): void;

    /** @param Builder<Model> $query */
    public function scopeUnimplementedLegacy(Builder $query): void;
}

final class Mention extends Model implements Mentions, AttributedMentions
{
    #[\Override]
    #[Scope]
    public function mentioning(Builder $query): void
    {
        $query->where('a', 1);
    }

    #[\Override]
    public function scopeMentionedLately(Builder $query): void
    {
        $query->where('a', 1);
    }

    #[\Override]
    public function mentionOrdinary(): void {}

    #[\Override]
    public function getMentionLabelAttribute(): string
    {
        return 'mention';
    }

    #[\Override]
    public function unattributedMentions(Builder $query): void
    {
        $query->where('a', 1);
    }
}

class MentionBase extends Model
{
    /** @param Builder<MentionBase> $query */
    #[Scope]
    public function archivedMentions(Builder $query): void
    {
        $query->where('a', 1);
    }
}

final class ArchivedMention extends MentionBase implements ArchivesMentions {}

class DraftMentionBase extends Model
{
    /**
     * No hook by itself: Laravel runs only the child's override, which does not call it.
     *
     * @param Builder<DraftMentionBase> $query
     */
    public function draftedMentions(Builder $query): void
    {
        $query->where('a', 1);
    }
}

final class DraftMention extends DraftMentionBase
{
    #[\Override]
    #[Scope]
    public function draftedMentions(Builder $query): void
    {
        $query->where('a', 2);
    }
}

function readMentions(object $subject): int
{
    if ($subject instanceof UnimplementedMentions) {
        return 0;
    }

    return Mention::query()->mentioning()->count()
        + Mention::query()->mentionedLately()->count()
        + ArchivedMention::query()->archivedMentions()->count()
        + DraftMention::query()->draftedMentions()->count();
}
