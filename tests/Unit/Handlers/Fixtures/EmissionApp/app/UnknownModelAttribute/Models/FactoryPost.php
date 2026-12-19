<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Factories\FactoryPostFactory;

/**
 * A `posts` model built through a factory (#699 factory paths).
 *
 * @property string|null $silent_property
 */
#[UseFactory(FactoryPostFactory::class)]
class FactoryPost extends Model
{
    /** @use HasFactory<FactoryPostFactory> */
    use HasFactory;

    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];

    public function getSilentAccessorAttribute(): string
    {
        return 'x';
    }
}
