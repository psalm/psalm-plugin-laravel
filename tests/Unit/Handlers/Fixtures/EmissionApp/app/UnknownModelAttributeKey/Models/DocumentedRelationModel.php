<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * IDE-helper style documentation of a relation: still no stored attribute.
 *
 * @property-read Collection<int, Post> $things
 */
class DocumentedRelationModel extends Model
{
    protected $table = 'authors';

    /** @return HasMany<Post, $this> */
    public function things(): HasMany
    {
        return $this->hasMany(Post::class, 'author_id');
    }
}
