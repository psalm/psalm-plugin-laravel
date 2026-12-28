<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Models;

use Illuminate\Database\Eloquent\Model;
use IndirectMethodReferencesFixture\Events;
use IndirectMethodReferencesFixture\Seeders\CatalogSeeder;

/** Laravel runs `new $this->dispatchesEvents[$event]($this)` for the events listed here (#2662). */
final class Article extends Model
{
    /** @var array<string, class-string> */
    protected $dispatchesEvents = [
        'saved' => Events\ArticleSaved::class,
        'deleted' => Events\ArticleDeleted::class,
    ];
}

abstract class BaseArticle extends Model
{
    protected $dispatchesEvents = ['created' => Events\ListedByParent::class];
}

final class NewsArticle extends BaseArticle {}

final class NotAModel
{
    /** @var array<string, class-string> */
    public array $dispatchesEvents = ['saved' => Events\ListedByPlainClass::class];
}

/** @return list<string> */
function consumeArticles(): array
{
    return [Article::class, NewsArticle::class, NotAModel::class, Events\NeverListed::class];
}

/** Uses an Orphan without naming it, in a file that Psalm analyses before that of the seeder. */
function readLastOrphan(CatalogSeeder $seeder): mixed
{
    return $seeder->lastOrphan?->getKey();
}
