<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\View\Component;

final class InlineBlade extends Component
{
    public string $exposed = '';

    public function exposedMethod(): int
    {
        return 1;
    }

    protected function hidden(): int
    {
        return 1;
    }

    #[\Override]
    public function render(): string
    {
        return '<b>{{ $exposed }}</b>';
    }
}
