<?php declare(strict_types=1);

use App\Models\BuilderShadowingModel;
use function Psalm\Testing\assertType;

function test_real_model_methods_shadow_builder_methods(BuilderShadowingModel $model): void
{
    $_static = BuilderShadowingModel::orderBy();
    $_instance = $model->orderByDesc();
    assertType('string', $_static);
    assertType('int', $_instance);
}
?>
