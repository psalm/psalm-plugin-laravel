<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Models;

use Illuminate\Database\Eloquent\Model;
use IndirectMethodReferencesFixture\Events;

/** Laravel runs `new $this->dispatchesEvents[$event]($this)` for the events listed here (#2662). */
final class Article extends Model
{
    /** @var array<string, class-string> */
    protected $dispatchesEvents = [
        'saved' => Events\ArticleSaved::class,
        'deleted' => Events\ArticleDeleted::class,
        'restored' => Events\PrivateArticleEvent::class,
    ];

    /** @var array<string, class-string> */
    public $otherEvents = ['saved' => Events\ListedInOtherProperty::class];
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
    return [
        Article::class,
        NewsArticle::class,
        NotAModel::class,
        Events\EventDependency::class,
        Events\NeverListed::class,
    ];
}
