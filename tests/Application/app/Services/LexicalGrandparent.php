<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Test fixture: the `parent` of {@see LexicalBase}.
 */
class LexicalGrandparent
{
    public function grand(): string
    {
        return 'grand';
    }
}
