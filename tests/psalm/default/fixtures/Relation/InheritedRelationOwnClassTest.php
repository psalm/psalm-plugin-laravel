<?php declare(strict_types=1);

use App\Models\Contract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Guards the registry relations() OWN-CLASS invariant.
 *
 * documentParts() is a plain-typed (non-generic) HasMany declared on the abstract PARENT
 * (AbstractDocument); Contract inherits it. The registry enumerates only the model's own methods, so
 * the inherited relation is NOT in Contract's relations() map — the property handler cannot pin the
 * related model via the registry, and the non-generic return type also blocks its Tier 1 generic
 * extraction, so it falls back to the imprecise Collection<int, Model> bound. (The method-call path,
 * `$contract->documentParts()`, does resolve through RelationMethodParser's declaring-class parse.)
 *
 * If relations() were ever changed to ancestor-walk (as scopes()/accessors() deliberately do),
 * Contract would resolve the precise Collection<int, Part> and this assertion would flip — catching
 * the regression.
 */

function inherited_relation_stays_own_class(Contract $contract): Collection
{
                                                                  
    $parts = $contract->documentParts; \Psalm\Testing\assertType('Collection<int, Model>', $parts);

    return $parts;
}

?>
