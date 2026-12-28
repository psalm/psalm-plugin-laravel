<?php // `->pivot` on a related model that no relation loaded is not reported (#2727)

declare(strict_types=1);

namespace App\Sandbox\Issue2727Unloaded;

use App\Models\Part;

/**
 * KNOWN LIMITATION: `find()` hydrates no pivot, so this reads null at run time. The type of the model does not tell how
 * it was loaded. See `ModelRegistrationHandler::registerPivotMixins()`.
 */
function found_by_id(): bool
{
    return Part::query()->findOrFail(1)->pivot !== null;
}
