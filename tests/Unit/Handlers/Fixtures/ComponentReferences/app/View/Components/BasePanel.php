<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\View\Component;

abstract class BasePanel extends Component
{
    public string $inherited = '';

    public string $inheritedUnread = '';

    public function __construct(int $_level = 1) {}

    public function inheritedMethod(): int
    {
        return 1;
    }

    public function inheritedUnreadMethod(): int
    {
        return 1;
    }
}
