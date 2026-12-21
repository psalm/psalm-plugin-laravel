<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Model;

final class BootOverridePublisher extends Model
{
    #[\Override]
    protected function bootIfNotBooted(): void
    {
        parent::bootIfNotBooted();
        static::$builder = LifecycleBuilder::class;
    }
}
