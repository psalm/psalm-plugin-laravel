<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** @extends Builder<CustomPublisher> */
final class PublisherBuilder extends Builder {}

#[UseEloquentBuilder(PublisherBuilder::class)]
final class CustomPublisher extends Model {}
