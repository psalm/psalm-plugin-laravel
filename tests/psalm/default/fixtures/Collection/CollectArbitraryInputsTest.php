<?php declare(strict_types=1);

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/808
 *
 * Laravel's runtime accepts far more than array/iterable/Arrayable in collect():
 * EnumeratesValues::getArrayableItems() routes null|scalar|UnitEnum through Arr::wrap()
 * and any other object through Arr::from(). Before this fix, every case below raised a
 * false-positive InvalidArgument. CollectHandler narrows TKey/TValue precisely for null,
 * scalars, and UnitEnum cases; other object shapes (DateTime, plain DTOs, Jsonable,
 * JsonSerializable, ...) defer to the stub's own inference - see
 * CollectionInputTypeResolver's docblock.
 */

use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

enum BackedSuit: string
{
    case Hearts = 'hearts';
}

final class PlainDto
{
    public int $id = 1;
    public string $name = 'dto';
}

final class SerializableThing implements \JsonSerializable
{
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['a' => 1];
    }
}

final class JsonableThing implements \Illuminate\Contracts\Support\Jsonable
{
    #[\Override]
    public function toJson($options = 0): string
    {
        return '{}';
    }
}

$_null = collect(null);
assertType('Collection<never, never>', $_null);

$_string = collect('foo');
assertType('Collection<0, \'foo\'>', $_string);

$_int = collect(1);
assertType('Collection<0, 1>', $_int);

$_float = collect(3.14);
assertType('Collection<0, 3.14>', $_float);

$_bool = collect(true);
assertType('Collection<0, true>', $_bool);

$_enum = collect(BackedSuit::Hearts);
assertType('Collection<0, BackedSuit::Hearts>', $_enum);

$_carbon = collect(now());
assertType('Collection<array-key, mixed>', $_carbon);

$_dateTime = collect(new \DateTime());
assertType('Collection<array-key, mixed>', $_dateTime);

$_dto = collect(new PlainDto());
assertType('Collection<array-key, mixed>', $_dto);

// (array) $obj coerces numeric-string property names to int keys (e.g. (array)
// json_decode('{"1":"a"}') === [1 => 'a']), so the plain-object fallback's key type must be
// array-key, not string (issue #808 review).
$_mixedKeyObject = collect((object) ['1' => 'a', 'foo' => 'b']);
assertType('Collection<array-key, mixed>', $_mixedKeyObject);

$_jsonSerializable = collect(new SerializableThing());
assertType('Collection<array-key, mixed>', $_jsonSerializable);

$_jsonable = collect(new JsonableThing());
assertType('Collection<array-key, mixed>', $_jsonable);

// Bare `object` (no known class, e.g. behind a parameter type-hint) defers the same way.
function bareObjectInput(object $o): Collection
{
    $collection = collect($o);
    assertType('Collection<array-key, mixed>', $collection);
    return $collection;
}

// Multi-atomic unions (e.g. `int|string`, `?string`) are left to the stub's own template
// inference rather than resolved branch-by-branch by the resolver (CollectionInputTypeResolver
// bails out on `count($atomics) !== 1`). Pins the current deferred behaviour: no false-positive
// InvalidArgument, and the stub's widened-but-unbound fallback shape.
function multiAtomicIntOrString(int|string $value): Collection
{
    $collection = collect($value);
    assertType('Collection<array-key, mixed>', $collection);
    return $collection;
}

function multiAtomicNullableString(?string $value): Collection
{
    $collection = collect($value);
    assertType('Collection<array-key, mixed>', $collection);
    return $collection;
}

// Canary for the partial trait re-declaration in EnumeratesValues.phpstub: make() is the only
// method re-declared there, but non-make() EnumeratesValues methods (avg(), contains()) must
// still resolve on base Collection through the trait merge. If a future Psalm change to
// stub-trait merging breaks that, this should fail loudly.
$_containsCanary = collect([1, 2, 3])->contains(2);
assertType('bool', $_containsCanary);

$_avgCanary = collect([1, 2, 3])->avg();
assertType('float|int|null', $_avgCanary);

// An enum that ALSO implements JsonSerializable must still wrap as [0 => $enumCase]: across the
// supported Laravel range, Arr::wrap() checks UnitEnum FIRST, unconditionally,
// regardless of what else the enum implements (issue #808 review).
enum SerializableSuit: string implements \JsonSerializable
{
    case Spades = 'spades';

    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->value;
    }
}

$_enumImplementsJsonSerializable = collect(SerializableSuit::Spades);
assertType('Collection<0, SerializableSuit::Spades>', $_enumImplementsJsonSerializable);

?>
