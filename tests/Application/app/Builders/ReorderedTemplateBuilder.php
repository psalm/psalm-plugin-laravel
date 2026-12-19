<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic custom builder whose own first template is NOT the model: `TModel` sits in slot 1.
 *
 * @template TOther
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class ReorderedTemplateBuilder extends Builder {}
