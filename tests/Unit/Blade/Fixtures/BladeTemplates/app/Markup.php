<?php

declare(strict_types=1);

namespace Fx;

use Illuminate\Contracts\Support\Htmlable;

/** An `Htmlable` with no `__toString()`: echoing it is a real fatal. */
final class Markup implements Htmlable
{
    #[\Override]
    public function toHtml(): string
    {
        return '';
    }
}
