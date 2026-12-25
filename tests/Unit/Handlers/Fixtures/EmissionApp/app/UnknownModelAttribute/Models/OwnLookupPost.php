<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Model;

/** Declares the lookup method itself, so its keys are the model's own business. */
class OwnLookupPost extends Model
{
    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];

    /** @param array<string, mixed> $attributes */
    public static function updateOrCreate(array $attributes): self
    {
        return self::query()->create(['title' => $attributes['headline'] ?? '']);
    }
}
