<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Model;

final class ConventionalBootPublisher extends Model
{
    protected static function bootHasAttributes(): void
    {
        static::$builder = LifecycleBuilder::class;
    }
}
