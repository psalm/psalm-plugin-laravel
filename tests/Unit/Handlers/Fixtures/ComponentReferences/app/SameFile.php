<?php

declare(strict_types=1);

namespace App;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class SameFile
{
    public static function component(): string
    {
        return SameFileComponent::class;
    }
}

final class SameFileComponent extends Component
{
    public function __construct(public string $unread = '') {}

    #[\Override]
    public function render(): View
    {
        return \view('components.empty-view');
    }
}
