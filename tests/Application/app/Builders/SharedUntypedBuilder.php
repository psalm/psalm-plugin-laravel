<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;

/** No `@extends`, no `@template`, shared by two unrelated models (#2731). */
final class SharedUntypedBuilder extends Builder {}
