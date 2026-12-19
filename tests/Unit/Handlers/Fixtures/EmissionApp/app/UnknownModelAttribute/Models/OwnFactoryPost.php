<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Factories\OwnFactoryPostFactory;

/** Declares its own `factory()`, so where its arguments go is not Laravel's rule. */
final class OwnFactoryPost extends Model
{
    /** @use HasFactory<OwnFactoryPostFactory> */
    use HasFactory;

    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];

    /**
     * @param mixed $count
     * @param mixed $state
     */
    public static function factory($count = null, $state = []): OwnFactoryPostFactory
    {
        return OwnFactoryPostFactory::new();
    }
}
