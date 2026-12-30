<?php declare(strict_types=1); // dissociate() leaves a withDefault() relation property null

namespace App\Sandbox\RelationWithDefaultDissociate;

use App\Models\Customer;
use App\Models\DefaultingModel;

use function Psalm\Testing\assertType;

/**
 * Known limitation: dissociate() caches null on the relation, so the property is null at runtime.
 * See {@see \Psalm\LaravelPlugin\Handlers\Eloquent\ModelRelationshipPropertyHandler::applyDefault()}.
 */
function dissociated_owner(DefaultingModel $record): void
{
    $record->owner()->dissociate();
    assertType('Customer', $record->owner);
}
