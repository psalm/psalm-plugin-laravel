<?php declare(strict_types=1);

use App\Models\Part;
use App\Models\PartReplacement;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use function Psalm\Testing\assertType;

/** @return BelongsTo<Supplier, Part> */
function issue2532_replacement_supplier(PartReplacement $replacement): BelongsTo
{
    $relation = $replacement->replacementSupplier();
    assertType('BelongsTo<Supplier, Part>', $relation);
    return $relation;
}
?>
