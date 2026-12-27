<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class Badge extends Component
{
    public string $readByCompactView = '';

    public function label(): string
    {
        return 'new';
    }

    #[\Override]
    public function render(): View
    {
        return \view('components.badge');
    }
}
