<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plain model on the `known_things` table (id, name, email, timestamps): a column, a cast, a modern
 * and a legacy accessor, a `@property`, a relation and an aggregate to key by.
 *
 * @property int<0, 5> $score
 */
class Item extends Model
{
    protected $table = 'known_things';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'email' => 'encrypted'];
    }

    /** @return Attribute<string, string> */
    protected function displayName(): Attribute
    {
        return Attribute::make(get: static fn(mixed $value): string => \ucfirst((string) $value));
    }

    public function getLegacyLabelAttribute(): string
    {
        return 'label';
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'author_id');
    }
}
