--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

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
    /** @psalm-check-type-exact $_callback = Collection<string, string>&static */

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_strict = Collection<string, string>&static */

    $_field = $items->duplicates('type');
    /** @psalm-check-type-exact $_field = Collection<string, mixed>&static */

    $_items = $items->duplicates();
    /** @psalm-check-type-exact $_items = Collection<string, DuplicatesItem>&static */
}

/** @param LazyCollection<string, DuplicatesItem> $items */
function lazy_collection_duplicates(LazyCollection $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_callback = LazyCollection<string, string>&static */

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_strict = LazyCollection<string, string>&static */

    $_field = $items->duplicates('type');
    /** @psalm-check-type-exact $_field = LazyCollection<string, mixed>&static */

    $_items = $items->duplicates();
    /** @psalm-check-type-exact $_items = LazyCollection<string, DuplicatesItem>&static */
}

/** @param Enumerable<string, DuplicatesItem> $items */
function enumerable_duplicates(Enumerable $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_callback = Enumerable<string, string>&static */

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_strict = Enumerable<string, string>&static */

    $_field = $items->duplicates('type');
    /** @psalm-check-type-exact $_field = Enumerable<string, mixed>&static */

    $_items = $items->duplicates();
    /** @psalm-check-type-exact $_items = Enumerable<string, DuplicatesItem>&static */
}
?>
--EXPECTF--
