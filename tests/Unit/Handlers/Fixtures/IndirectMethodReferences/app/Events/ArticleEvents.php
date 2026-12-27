<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Events;

final class EventDependency
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ArticleSaved
{
    /** Laravel passes the model only, it autowires nothing. */
    public function __construct(object $_article, EventDependency $_dependency) {}
}

final class PrivateArticleEvent
{
    private function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ArticleDeleted
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ListedByParent
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ListedInOtherProperty
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ListedByPlainClass
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class NeverListed
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}
