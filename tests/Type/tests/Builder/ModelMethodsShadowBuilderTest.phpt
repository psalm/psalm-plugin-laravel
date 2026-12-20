--FILE--
<?php declare(strict_types=1);

use App\Models\BuilderShadowingModel;

function test_real_model_methods_shadow_builder_methods(BuilderShadowingModel $model): void
{
    $_static = BuilderShadowingModel::orderBy();
    /** @psalm-check-type-exact $_static = string */
    $_instance = $model->orderByDesc();
    /** @psalm-check-type-exact $_instance = int */
}
?>
--EXPECTF--
