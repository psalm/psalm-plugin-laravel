<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic base whose model template is in slot 1.
 *
 * @template TOther
 * @template TModel of Model
 * @extends Builder<TModel>
 */
class ReorderedBaseBuilder extends Builder {}
