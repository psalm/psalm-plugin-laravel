<?php declare(strict_types=1); // a relation with withDefault() is never null as a property

namespace App\Sandbox\RelationWithDefault;

use App\Models\Customer;
use App\Models\DefaultingModel;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;

use function Psalm\Testing\assertType;

function with_default(DefaultingModel $record): void
{
    assertType('Customer', $record->owner);
    assertType('Customer', $record->arrayOwner);
    assertType('Customer', $record->closureOwner);
    assertType('Vehicle', $record->preview);
    assertType('Customer', $record->creator);
    assertType('Customer', $record->author);
    assertType('Customer', $record->delegatedOwner);
}

function without_default(DefaultingModel $record): void
{
    assertType('Customer|null', $record->plainOwner);
    assertType('Customer|null', $record->falseOwner);
    assertType('Customer|null', $record->emptyOwner);
    assertType('Customer|null', $record->variableOwner);
    assertType('Customer|null', $record->sometimesOwner);
    assertType('Customer|null', $record->disabledOwner);
    assertType('Customer|null', $record->editor);
}

// An empty type column makes the default an instance of the declaring model.
function morph_to(DefaultingModel $record): void
{
    assertType('Model', $record->commentable);
    assertType('Customer|DefaultingModel|Vehicle', $record->subject);
}
