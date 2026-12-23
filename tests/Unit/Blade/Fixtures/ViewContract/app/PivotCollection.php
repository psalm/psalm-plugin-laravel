<?php

declare(strict_types=1);

namespace ViewContractFixture;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class PivotTag extends Model {}

final class PivotAuthor extends Model {}

final class PivotPost extends Model
{
    /** @return BelongsToMany<PivotTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PivotTag::class)->withPivot('position');
    }

    /** @return BelongsToMany<PivotAuthor, $this> */
    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(PivotAuthor::class)->withPivot('position');
    }
}

final class PivotCollection
{
    public function tags(PivotPost $post): View
    {
        return view('pivot-tags', ['tags' => $post->tags()->get()]);
    }

    public function anotherModel(PivotPost $post): View
    {
        return view('pivot-tags', ['tags' => $post->authors()->get()]);
    }
}
