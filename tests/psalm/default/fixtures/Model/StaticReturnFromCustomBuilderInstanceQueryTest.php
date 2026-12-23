<?php declare(strict_types=1);

use App\Builders\CovariantNonFinalCustomBuilder;
use App\Builders\NonFinalCustomBuilder;
use App\Models\CovariantNonFinalCustomBuilderModel;
use App\Models\NonFinalCustomBuilderModel;

/**
 * @param NonFinalCustomBuilder<NonFinalCustomBuilderModel> $builder
 */
function accepts_invariant_builder_for_exact_model(NonFinalCustomBuilder $builder): void
{
    $_model = $builder->getModel();
                                                                        \Psalm\Testing\assertType('NonFinalCustomBuilderModel', $_model);
}

/**
 * Non-final invariant custom-builder models keep the exact model template so assigning
 * the result to invariant `CustomBuilder<Model>` consumers does not become a false positive.
 */
function invariant_custom_builder_instance_query_methods_use_exact_model(NonFinalCustomBuilderModel $model): void
{
    $_newQuery = $model->newQuery();
                                                                                                 

    $_scoped = $model->registerGlobalScopes($model->newModelQuery()); \Psalm\Testing\assertType('NonFinalCustomBuilder<NonFinalCustomBuilderModel>', $_newQuery);
                                                                                               

    accepts_invariant_builder_for_exact_model($model->newQuery()); \Psalm\Testing\assertType('NonFinalCustomBuilder<NonFinalCustomBuilderModel>', $_scoped);
}

/**
 * Covariant custom-builder templates can safely keep `$this`/`static`, which prevents
 * terminal model-returning builder calls from flattening `static` to the base model.
 */
function covariant_custom_builder_instance_query_methods_preserve_static(CovariantNonFinalCustomBuilderModel $model): void
{
    $_newQuery = $model->newQuery();
                                                                                                                          

    $_query = CovariantNonFinalCustomBuilderModel::query(); \Psalm\Testing\assertType('CovariantNonFinalCustomBuilder<CovariantNonFinalCustomBuilderModel&static>', $_newQuery);
                                                                                                                       

    $_scoped = $model->registerGlobalScopes($model->newModelQuery()); \Psalm\Testing\assertType('CovariantNonFinalCustomBuilder<CovariantNonFinalCustomBuilderModel&static>', $_query);
                                                                                                                        

    CovariantNonFinalCustomBuilderModel::viaQuery(); \Psalm\Testing\assertType('CovariantNonFinalCustomBuilder<CovariantNonFinalCustomBuilderModel&static>', $_scoped);
    $model->viaNewQuery();
    $model->viaNewModelQuery();
    $model->viaNewQueryWithoutRelationships();
    $model->viaNewQueryWithoutScopes();
    $model->viaNewQueryWithoutScope();
    $model->viaNewQueryForRestoration();
}
?>
