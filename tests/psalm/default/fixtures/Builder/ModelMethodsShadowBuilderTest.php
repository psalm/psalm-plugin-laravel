<?php declare(strict_types=1);

use App\Models\BuilderShadowingModel;

function test_real_model_methods_shadow_builder_methods(BuilderShadowingModel $model): void
{
    $_static = BuilderShadowingModel::orderBy();
                                                    
    $_instance = $model->orderByDesc(); \Psalm\Testing\assertType('string', $_static);
                                                    \Psalm\Testing\assertType('int', $_instance);
}
?>
