<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class DynamicName extends Component
{
    public string $exposed = '';

    public function __construct(private readonly string $template) {}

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
        return \view($this->template);
    }
}
