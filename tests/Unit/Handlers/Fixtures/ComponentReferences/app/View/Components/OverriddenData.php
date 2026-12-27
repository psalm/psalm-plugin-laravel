<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class OverriddenData extends Component
{
    public string $exposed = '';

    #[\Override]
    public function data(): array
    {
        return ['renamed' => $this] + parent::data();
    }

    #[\Override]
    public function render(): View
    {
        return \view('components.empty-view');
    }
}
