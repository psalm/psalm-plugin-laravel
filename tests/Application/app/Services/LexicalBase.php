<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\KnowsItsUser;

/**
 * Test fixture: imports {@see KnowsItsUser}, so that trait's `self` is this class, not the root below.
 * Its `@method` tag is inherited by the root and keeps this class as its `self` context.
 *
 * @method bool pseudoAccepts(self $candidate)
 */
class LexicalBase extends LexicalGrandparent
{
    use KnowsItsUser;
}
