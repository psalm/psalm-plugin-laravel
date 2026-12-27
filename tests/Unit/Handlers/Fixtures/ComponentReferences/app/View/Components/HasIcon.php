<?php

declare(strict_types=1);

namespace App\View\Components;

trait HasIcon
{
    public string $iconUnread = '';

    public function iconMethod(): int
    {
        return 1;
    }

    public function iconUnreadMethod(): int
    {
        return 1;
    }
}
