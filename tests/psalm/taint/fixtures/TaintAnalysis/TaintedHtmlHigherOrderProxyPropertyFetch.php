<?php declare(strict_types=1);

use Illuminate\Support\Collection;

final class ProxyTaintItem
{
    public function __construct(public string $secret) {}
}

/** @psalm-taint-source input */
function proxyTaintUserInput(): string
{
    return '';
}

function proxyTaintFill(): ProxyTaintItem
{
    return new ProxyTaintItem(proxyTaintUserInput());
}

/** @param Collection<int, ProxyTaintItem> $items */
function proxyTaintRender(Collection $items): void
{
    // The retyped `$items->map->secret` keeps the item property's taint edges.
    foreach ($items->map->secret as $secret) {
        echo $secret; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    }
}
?>
