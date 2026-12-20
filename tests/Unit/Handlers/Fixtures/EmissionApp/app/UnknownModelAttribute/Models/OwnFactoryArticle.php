<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Factories\OwnFactoryArticleFactory;

/** Declares its own `factory()`, so where its arguments go is not Laravel's rule. */
final class OwnFactoryArticle extends Model
{
    /** @use HasFactory<OwnFactoryArticleFactory> */
    use HasFactory;

    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];

    /**
     * @param mixed $count
     * @param mixed $state
     */
    public static function factory($count = null, $state = []): OwnFactoryArticleFactory
    {
        return OwnFactoryArticleFactory::new();
    }
}
