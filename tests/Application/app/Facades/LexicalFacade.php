<?php

declare(strict_types=1);

namespace App\Facades;

use App\Services\LexicalRoot;
use Illuminate\Support\Facades\Facade;

/**
 * Test fixture: no `@method` seal, every call forwards to {@see LexicalRoot} through the plugin.
 */
class LexicalFacade extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return LexicalRoot::class;
    }
}
