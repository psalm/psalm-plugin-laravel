<?php

declare(strict_types=1);

namespace PsalterFixture\Cases;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class FixedPost extends Model
{
    public static function published(): void
    {
        FixedPost::query()->where('published', true);

        $closure = function (): void {
            FixedPost::query()->find(1);
        };
        $closure();
    }

    /** @param Builder<self> $query */
    protected function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}

final class FixedAuthor extends Model
{
    public function loadPosts(): void
    {
        FixedPost::query()->where('author_id', 1);
    }
}

trait FindsFixedPosts
{
    public static function drafts(): void
    {
        FixedPost::query()->where('draft', true);
    }
}

final class FixedTraitHost
{
    use FindsFixedPosts;
}

function fixedCalls(): void
{
    FixedPost::query()->where('title', 'a');
    FixedPost::query()->active();
    FixedPost::query()->create(['title' => 'a']);
    FixedPost:: /* kept */ query()->where('title', 'a')
        ->orderBy('title')
        ->get();
    FixedPost::query()->where('id', FixedPost::query()->value('id'));
}
