--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
if (!method_exists(\Illuminate\Support\Collection::class, 'newInstance')) {
    echo 'skip Collection::newInstance() needs a newer Laravel 13';
}
--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\GroupByNestedSelectorsNewInstance;

use Illuminate\Support\Collection;

final class Rule
{
    public string $type = '';
}

/**
 * Split from GroupByNestedSelectorsDeclineTest.phpt: Laravel 12 has no newInstance(), so the attribute is wrong there.
 *
 * @extends Collection<int, Rule>
 */
final class OwnNewInstance extends Collection
{
    /**
     * @param \Illuminate\Contracts\Support\Arrayable<int, Rule>|iterable<int, Rule>|null $items
     * @return static
     */
    #[\Override]
    protected function newInstance($items = [])
    {
        return new static($items);
    }
}

function own_new_instance_declines(OwnNewInstance $newInstance): void
{
    $_newInstance = $newInstance->groupBy('type');
    /** @psalm-check-type-exact $_newInstance = OwnNewInstance */
}
?>
--EXPECTF--
