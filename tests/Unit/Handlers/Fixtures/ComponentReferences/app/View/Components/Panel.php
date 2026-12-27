<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;

final class Panel extends BasePanel
{
    use HasIcon;

    public string $excepted = '';

    public string $readByInclude = '';

    /** @var list<string> */
    public static array $static = [];

    #[\Override]
    protected $except = ['excepted'];

    #[\Override]
    public function render(): View
    {
        return \view('components.panel');
    }
}
