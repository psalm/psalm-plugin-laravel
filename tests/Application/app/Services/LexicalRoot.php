<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Test fixture for {@see \App\Facades\LexicalFacade}: the facade root, a subclass of the trait's user.
 */
class LexicalRoot extends LexicalBase
{
    public function rootOnly(): string
    {
        return 'root';
    }
}
