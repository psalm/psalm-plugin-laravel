<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

final class DuplicatesItem
{
    public string $type = '';
}

/**
 * duplicates() maps the items through the callback and returns the repeated results under the items' keys:
 * `collect([$a, $b])->duplicates(fn ($i) => $i->type)` is `[1 => 'x']`, not `[1 => $b]`.
 *
 * @param Collection<string, DuplicatesItem> $items
 */
function collection_duplicates(Collection $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    assertType('Collection<string, string>', $_callback);

    $_field = $items->duplicates('type');
    assertType('Collection<string, string>', $_strict);

    $_items = $items->duplicates();
    assertType('Collection<string, mixed>', $_field);
    assertType('Collection<string, DuplicatesItem>', $_items);
}

/** @param LazyCollection<string, DuplicatesItem> $items */
function lazy_collection_duplicates(LazyCollection $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    assertType('LazyCollection<string, string>', $_callback);

    $_field = $items->duplicates('type');
    assertType('LazyCollection<string, string>', $_strict);

    $_items = $items->duplicates();
    assertType('LazyCollection<string, mixed>', $_field);
    assertType('LazyCollection<string, DuplicatesItem>', $_items);
}

/** @param Enumerable<string, DuplicatesItem> $items */
function enumerable_duplicates(Enumerable $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    assertType('Enumerable<string, string>', $_callback);

    $_field = $items->duplicates('type');
    assertType('Enumerable<string, string>', $_strict);

    $_items = $items->duplicates();
    assertType('Enumerable<string, mixed>', $_field);
    assertType('Enumerable<string, DuplicatesItem>', $_items);
}
?>
