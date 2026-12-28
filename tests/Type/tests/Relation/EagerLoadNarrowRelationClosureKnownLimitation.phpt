--FILE--
<?php declare(strict_types=1);

use App\Models\DamageReport;
use Illuminate\Database\Eloquent\Builder;

/*
 * Where the relation is not resolved, a closure naming a wrong class is not reported: it receives a `MorphTo`,
 * not a `Builder`. See the docblock of `Model::with()` in stubs/common/Database/Eloquent/Model.phpstub.
 */
function test_builder_closure_on_unresolved_relation(): void
{
    DamageReport::with(['reportable' => function (Builder $query): void {
        $query->limit(1);
    }]);
}
?>
--EXPECTF--
