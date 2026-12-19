<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\AbstractValueOverridingBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * Abstract base whose attribute-declared builder overrides `value()`. The plugin leaves abstract bases on the
 * base Builder, yet at runtime the override runs.
 *
 * @property string $label
 */
#[UseEloquentBuilder(AbstractValueOverridingBuilder::class)]
abstract class AbstractValueOverridingModel extends Model {}
