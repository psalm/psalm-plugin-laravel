--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
// #[UseEloquentBuilder] does not exist on Laravel 11.
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.19.0');
--FILE--
<?php declare(strict_types=1);

use App\Builders\BuilderMacroModelBuilder;
use App\Models\BuilderMacroModel;

/** The case of WhereClosureCustomBuilderTest for a builder named by #[UseEloquentBuilder]. */
function test_builder_named_by_attribute(): void
{
    BuilderMacroModel::query()->where(function (BuilderMacroModelBuilder $q): void {
        $q->where('id', 1);
    });
}
?>
--EXPECTF--
