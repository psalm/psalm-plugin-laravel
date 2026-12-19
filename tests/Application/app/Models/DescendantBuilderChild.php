<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\AbstractValueOverridingBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;

#[UseEloquentBuilder(AbstractValueOverridingBuilder::class)]
final class DescendantBuilderChild extends DescendantBuilderBase {}
