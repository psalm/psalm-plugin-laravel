<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Factories\ConstructedPostFactory;

/**
 * Maps a virtual key in its constructor. A factory builds the model with `new $model($attributes)`, so
 * the mapping applies there; `Model::create()` passes no attributes to the constructor.
 */
#[UseFactory(ConstructedPostFactory::class)]
class ConstructedPost extends Model
{
    /** @use HasFactory<ConstructedPostFactory> */
    use HasFactory;

    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];

    /** @param array<string, mixed> $attributes */
    public function __construct(array $attributes = [])
    {
        if (isset($attributes['headline'])) {
            $attributes['title'] = $attributes['headline'];
            unset($attributes['headline']);
        }

        parent::__construct($attributes);
    }
}
