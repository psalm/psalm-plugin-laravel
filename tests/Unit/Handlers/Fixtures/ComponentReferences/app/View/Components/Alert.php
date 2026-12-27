<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class Alert extends Component
{
    public readonly string $title;

    public function __construct(public string $message, public string $neverRead = '')
    {
        $this->title = $this->buildTitle();
    }

    public function isUrgent(): bool
    {
        return $this->message === 'urgent';
    }

    public function neverCalled(): bool
    {
        return true;
    }

    private function buildTitle(): string
    {
        return \strtoupper($this->message);
    }

    #[\Override]
    public function render(): View
    {
        return \view('components.alert');
    }
}
