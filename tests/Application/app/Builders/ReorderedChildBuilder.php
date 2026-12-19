<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Model;

/**
 * Second level over {@see ReorderedBaseBuilder}: the model template stays in slot 1, under a different name.
 *
 * @template TOuter
 * @template TChild of Model
 * @extends ReorderedBaseBuilder<TOuter, TChild>
 */
final class ReorderedChildBuilder extends ReorderedBaseBuilder {}
