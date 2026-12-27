<?php

declare(strict_types=1);

namespace App;

use App\View\Components\OnlyFromDeadCode;
use App\View\Components\PhpOnly;

final class Registry
{
    /** @return list<class-string> */
    public static function components(): array
    {
        return [PhpOnly::class];
    }

    public static function deadMethod(): string
    {
        return OnlyFromDeadCode::class;
    }
}
