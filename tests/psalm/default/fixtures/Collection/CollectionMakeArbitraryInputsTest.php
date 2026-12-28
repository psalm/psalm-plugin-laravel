<?php declare(strict_types=1);

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/808
 *
 * Collection::make() is inherited from Illuminate\Support\Traits\EnumeratesValues, and its
 * `$items` param is widened at that trait (not by re-declaring make() on Collection) so that
 * subclass static calls - e.g. \Illuminate\Database\Eloquent\Collection::make() - resolve the
 * same widened signature. See stubs/common/Support/Traits/EnumeratesValues.phpstub.
 */

use App\Collections\WorkOrderCollection;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use function Psalm\Testing\assertType;

enum MakeWidgetColor: string
{
    case Red = 'red';
}

final class MakePlainDto
{
    public int $id = 1;
    public string $name = 'dto';
}

$_noArgs = Collection::make();
assertType('Collection<never, never>', $_noArgs);

$_null = Collection::make(null);
assertType('Collection<never, never>', $_null);

$_string = Collection::make('str');
assertType('Collection<0, \'str\'>', $_string);

$_array = Collection::make([1, 2, 3]);
assertType('Collection<int<0, 2>, 1|2|3>', $_array);

/** @var Collection<int, string> $existing */
$existing = new Collection(['x']);
$_fromCollection = Collection::make($existing);
assertType('Collection<int, string>', $_fromCollection);

$_enum = Collection::make(MakeWidgetColor::Red);
assertType('Collection<0, MakeWidgetColor::Red>', $_enum);

// Defers to the stub's own inference (the resolver only resolves null/scalar/enum), so a plain
// object argument never reaches CollectionMakeHandler's answer.
$_dto = Collection::make(new MakePlainDto());
assertType('Collection<array-key, mixed>', $_dto);

// Subclass static call: the same widened trait signature must apply here too, not just to
// direct Collection::make() calls (this was the empirically-confirmed dispatch gap, see PR body).
$_eloquentEmpty = EloquentCollection::make([]);
assertType('EloquentCollection<never, never>', $_eloquentEmpty);

$_eloquentString = EloquentCollection::make('str');
assertType('EloquentCollection<0, \'str\'>', $_eloquentString);

// Chained user-subclass LSB proof: the widened make() signature must preserve the called
// subclass through a subsequent custom-method call, not collapse to the base Collection.
$_workOrderChain = WorkOrderCollection::make('str')->totalLaborHours();
assertType('float', $_workOrderChain);

?>
