<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Model;

final class BootHookPublisher extends Model
{
    #[Boot]
    protected static function selectBuilder(): void
    {
        static::$builder = LifecycleBuilder::class;
    }
}
