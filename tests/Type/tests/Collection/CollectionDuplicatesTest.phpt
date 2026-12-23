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
    /** @psalm-check-type-exact $_callback = Collection<string, string> */

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_strict = Collection<string, string> */

    $_field = $items->duplicates('type');
    /** @psalm-check-type-exact $_field = Collection<string, mixed> */

    $_items = $items->duplicates();
    /** @psalm-check-type-exact $_items = Collection<string, DuplicatesItem> */
}

/** @param LazyCollection<string, DuplicatesItem> $items */
function lazy_collection_duplicates(LazyCollection $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_callback = LazyCollection<string, string> */

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_strict = LazyCollection<string, string> */

    $_field = $items->duplicates('type');
    /** @psalm-check-type-exact $_field = LazyCollection<string, mixed> */

    $_items = $items->duplicates();
    /** @psalm-check-type-exact $_items = LazyCollection<string, DuplicatesItem> */
}

/** @param Enumerable<string, DuplicatesItem> $items */
function enumerable_duplicates(Enumerable $items): void
{
    $_callback = $items->duplicates(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_callback = Enumerable<string, string> */

    $_strict = $items->duplicatesStrict(fn (DuplicatesItem $item): string => $item->type);
    /** @psalm-check-type-exact $_strict = Enumerable<string, string> */

    $_field = $items->duplicates('type');
    /** @psalm-check-type-exact $_field = Enumerable<string, mixed> */

    $_items = $items->duplicates();
    /** @psalm-check-type-exact $_items = Enumerable<string, DuplicatesItem> */
}
?>
--EXPECTF--
