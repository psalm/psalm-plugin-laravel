<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;

/**
 * No `@extends`, no `@template`, used by one model (#2731).
 */
final class UntypedBuilder extends Builder
{
    public function published(): self
    {
        return $this->where('published', true);
    }
}
