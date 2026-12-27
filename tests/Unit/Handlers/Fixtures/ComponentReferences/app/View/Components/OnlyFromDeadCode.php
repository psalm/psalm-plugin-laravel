<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class OnlyFromDeadCode extends Component
{
    public function __construct()
    {
        (new UsedByOnlyFromDeadCode())->run();
    }

    #[\Override]
    public function render(): View
    {
        return \view('components.empty-view');
    }
}
