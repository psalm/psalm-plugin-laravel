<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\KnowsItsUser;

/**
 * Test fixture: imports {@see KnowsItsUser}, so that trait's `self` is this class, not the root below.
 */
class LexicalBase
{
    use KnowsItsUser;
}
