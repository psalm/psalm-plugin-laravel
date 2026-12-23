<?php declare(strict_types=1);

use App\Models\Part;
use App\Models\PartReplacement;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @return BelongsTo<Supplier, Part> */
function issue2532_replacement_supplier(PartReplacement $replacement): BelongsTo
{
    $relation = $replacement->replacementSupplier();
                                                                         \Psalm\Testing\assertType('BelongsTo<Supplier, Part>', $relation);
    return $relation;
}
?>
