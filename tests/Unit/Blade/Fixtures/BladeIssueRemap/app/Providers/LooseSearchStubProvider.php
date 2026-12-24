<?php

declare(strict_types=1);

namespace BladeIssueRemapFixture\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Stands in for a vendor directive that writes the callee of a loose search itself and passes the
 * author's arguments through: `@inlist($q, ['a'])` compiles to `in_array($q, ['a'])`, text the
 * template never holds (#2447).
 */
final class LooseSearchStubProvider extends ServiceProvider
{
    public function boot(): void
    {
        Blade::directive('inlist', static fn(string $expression): string => "<?php if (in_array({$expression})): ?>");
        Blade::directive('endinlist', static fn(): string => '<?php endif; ?>');
    }
}
