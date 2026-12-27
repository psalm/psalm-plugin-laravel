<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class EmptyView extends Component
{
    public string $exposed = '';

    public function __construct(int $_level = 1) {}

    public function exposedMethod(): int
    {
        return 1;
    }

    protected function hidden(): int
    {
        return 1;
    }

    #[\Override]
    public function render(): View
    {
        return \view('components.empty-view');
    }
}
