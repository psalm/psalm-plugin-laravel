<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use RelationDefaultsFixture\Models\RelatedModel;
use RelationDefaultsFixture\Models\ResolverChildModel;
use RelationDefaultsFixture\Models\ResolverParentModel;

// A real bootstrap/app.php (branch 1 of ApplicationProvider::doGetApp()), not the Testbench
// package-mode fallback (branch 3). Only this boot path reads this directory's database/migrations
// (database_path()), config/filesystems.php (arms UnconfiguredFilesystemDisk with these disks) and,
// through withRouting(), routes/web.php (the named-route table). The Testbench branch anchors all of
// them at its bundled skeleton regardless of the analysed project (see
// ApplicationProvider::retargetConfigPathAtProjectRoot()'s docblock).
$app = Application::configure(basePath: \dirname(__DIR__))
    ->withRouting(web: __DIR__ . '/../routes/web.php')
    ->create();

// DynamicWhereSchemaColumns: Builder::__call dispatches macros before any query forwarding, so this must
// win over the schema-derived dynamic where for the `tag_id` column. The string param and return
// deliberately differ from the column's integer type.
Builder::macro('whereTagId', static fn(string $tag): string => $tag);

// Relation::__call consults Relation macros only on relation receivers, so this must not veto the
// direct model forms; Query\Builder macros never change the Eloquent wrapper's return value.
Relation::macro('whereFilterType', static fn(string $type): string => $type);
QueryBuilder::macro('whereOwnerId', static fn(int $id): string => (string) $id);

$replacement = function (): BelongsTo {
    return clone $this;
};
BelongsTo::macro('WithoutGlobalScopes', $replacement);
if (\getenv('PSALM_TEST_SHADOW_FORWARDED_RELATION') === '1') {
    BelongsTo::macro('withoutGlobalScopes', $replacement);
}

// RequestValidateThrows: replaces Laravel's `validateWithBag` macro once the framework registered it. The
// replacement carries no ValidationException guarantee, so MacroHandler must not attach the framework throws.
$app->booted(static fn() => Request::macro('validateWithBag', static fn(string $errorBag, array $rules): array => []));

// UndefinedModelRelationDefaults: resolvers registered while the plugin boots the app. Registering one loads the
// model, and Psalm only runs autoload.php after plugin init, so a minimal loader for the namespace comes first.
\spl_autoload_register(static function (string $class): void {
    $prefix = 'RelationDefaultsFixture\\';

    if (!\str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/../app/UndefinedModelRelationDefaults/' . \str_replace('\\', '/', \substr($class, \strlen($prefix))) . '.php';

    if (\is_file($file)) {
        require_once $file;
    }
});
ResolverParentModel::resolveRelationUsing('parentResolver', static fn(ResolverParentModel $model) => $model->hasMany(RelatedModel::class));
ResolverChildModel::resolveRelationUsing('childOnlyResolver', static fn(ResolverChildModel $model) => $model->hasMany(RelatedModel::class));

return $app;
