<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\Auth\RequestHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistryBuilder;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelAggregateLoadHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelRelationMissingTypeArgumentsHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\CastResolver;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\DynamicWhereResolver;
use Psalm\LaravelPlugin\Handlers\Filesystem\StorageHandler;
use Psalm\LaravelPlugin\Handlers\References\IndirectMethodReferenceHandler;
use Psalm\LaravelPlugin\Handlers\Rules\UndefinedModelRelationHandler;
use Psalm\LaravelPlugin\Handlers\Rules\UnknownModelAttributeHandler;
use Psalm\LaravelPlugin\Handlers\Rules\UnregisteredRouteNameHandler;
use Psalm\LaravelPlugin\Handlers\Rules\UnresolvableAppendedModelAttributeHandler;
use Symfony\Component\Process\Process;

/**
 * End-to-end guard for handler behavior that cannot be observed from a type test or in-process, run as
 * ONE real `vendor/bin/psalm` over ONE fixture app (Fixtures/EmissionApp) that every test below reads
 * from. Each scenario lives in its own `app/<Scenario>/` directory, and a test asserts only on findings
 * from its own directory, so scenarios cannot interfere.
 *
 * Why not type tests: the psalm-tester harness boots the Testbench fallback (no migrations, routes, or
 * `config/filesystems.php` of the analysed project), passes the snippet as a file argument (Psalm only
 * runs whole-program dead-code detection over `<projectFiles>`), and never registers models for the
 * metadata warm-up (classes declared in a type test are not autoloadable, and `is_a(..., true)` must be able to
 * fire a class file to reproduce the autoload crashes). The fixture therefore has a real
 * `bootstrap/app.php`, migrations, a disk config, a route file, and a private-namespace autoloader.
 *
 * Boots Laravel once (~6s) instead of once per scenario; the run uses a private cache directory because
 * the plugin caches the migration schema outside `--no-cache`, which would skip the init-time build.
 */
#[CoversClass(UnknownModelAttributeHandler::class)]
#[CoversClass(UndefinedModelRelationHandler::class)]
#[CoversClass(ModelAggregateLoadHandler::class)]
#[CoversClass(ModelRelationMissingTypeArgumentsHandler::class)]
#[CoversClass(CastResolver::class)]
#[CoversClass(ModelMetadataRegistryBuilder::class)]
#[CoversClass(SchemaAggregator::class)]
#[CoversClass(IndirectMethodReferenceHandler::class)]
#[CoversClass(DynamicWhereResolver::class)]
#[CoversClass(UnresolvableAppendedModelAttributeHandler::class)]
#[CoversClass(StorageHandler::class)]
#[CoversClass(UnregisteredRouteNameHandler::class)]
#[CoversClass(RequestHandler::class)]
#[Group('subprocess')]
final class EmissionAppTest extends TestCase
{
    /**
     * UnknownModelAttribute: flagged key => ["Receiver::method" the message must start with, short name
     * of the model it must name]; keys are unique across the scenario.
     *
     * @var array<string, array{string, string}>
     */
    private const EXPECTED_CREATION_PATH_FINDINGS = [
        'typo_query' => ['Builder::create', 'KnownThing'],
        'typo_postquery' => ['PostBuilder::create', 'Post'],
        'typo_postbuilder' => ['PostBuilder::forceCreate', 'Post'],
        'typo_genericbuilder' => ['GenericBuilder::make', 'Post'],
        'typo_hasmany' => ['HasMany::create', 'Post'],
        'typo_forcequiet' => ['HasMany::forceCreateQuietly', 'Post'],
        'typo_chained' => ['HasMany::create', 'Post'],
        'typo_named' => ['HasMany::create', 'Post'],
        'typo_namedrecords' => ['HasMany::createMany', 'Post'],
        'typo_make' => ['HasMany::make', 'Post'],
        'typo_makemany' => ['HasMany::makeMany', 'Post'],
        'typo_many' => ['HasMany::createMany', 'Post'],
        'typo_tag' => ['BelongsToMany::create', 'Tag'],
        'typo_tagmany' => ['BelongsToMany::createMany', 'Tag'],
        'typo_morphmany' => ['MorphMany::create', 'Post'],
        'typo_morphtomany' => ['MorphToMany::create', 'Tag'],
        'typo_nullsafe' => ['Builder::create', 'Post'],
        'typo_reordered' => ['BelongsToMany::create', 'Tag'],
        'typo_reordered_many' => ['BelongsToMany::createMany', 'Tag'],
        'typo_stock_control' => ['Tag::create', 'Tag'],
        'typo_this_relation' => ['HasMany::create', 'Post'],
        'typo_this_builder' => ['PostBuilder::create', 'Post'],
        // Model factories: every key reaches `new $model($attributes)` under Model::unguarded().
        'typo_factory_create' => ['ArticleFactory::create', 'Article'],
        'typo_factory_make' => ['ArticleFactory::make', 'Article'],
        'typo_factory_create_quietly' => ['ArticleFactory::createQuietly', 'Article'],
        'typo_factory_create_one' => ['ArticleFactory::createOne', 'Article'],
        'typo_factory_create_one_quietly' => ['ArticleFactory::createOneQuietly', 'Article'],
        'typo_factory_make_one' => ['ArticleFactory::makeOne', 'Article'],
        'typo_factory_lazy' => ['ArticleFactory::lazy', 'Article'],
        'typo_factory_create_many' => ['ArticleFactory::createMany', 'Article'],
        'typo_factory_create_many_quietly' => ['ArticleFactory::createManyQuietly', 'Article'],
        'typo_factory_state' => ['ArticleFactory::state', 'Article'],
        'typo_factory_state_fn' => ['ArticleFactory::state', 'Article'],
        'typo_factory_prepend_state' => ['ArticleFactory::prependState', 'Article'],
        'typo_factory_set' => ['ArticleFactory::set', 'Article'],
        'typo_factory_sequence' => ['ArticleFactory::sequence', 'Article'],
        'typo_factory_sequence_fn' => ['ArticleFactory::sequence', 'Article'],
        'typo_factory_each_sequence' => ['ArticleFactory::forEachSequence', 'Article'],
        'typo_factory_cross_join' => ['ArticleFactory::crossJoinSequence', 'Article'],
        'typo_factory_new' => ['ArticleFactory::new', 'Article'],
        'typo_factory_static_new' => ['ArticleFactory::new', 'Article'],
        'typo_factory_this_state' => ['ArticleFactory::state', 'Article'],
        'typo_factory_model_state' => ['Article::factory', 'Article'],
        'typo_factory_model_count_state' => ['Article::factory', 'Article'],
        'typo_factory_model_named_state' => ['Article::factory', 'Article'],
        'typo_factory_union_counts' => ['ArticleFactory::create', 'Article'],
        'typo_factory_base' => ['Factory::make', 'Article'],
        'typo_factory_use_model_wins' => ['UseModelWinsFactory::create', 'Article'],
        'typo_factory_docblock_model' => ['DocblockModelFactory::create', 'Article'],
        'typo_ctor_model_create' => ['ConstructedPost::create', 'ConstructedPost'],
        // #2347: lookup calls that create the model from two maps.
        'typo_static_attributes' => ['Post::updateOrCreate', 'Post'],
        'typo_static_values' => ['Post::updateOrCreate', 'Post'],
        'typo_static_increment' => ['Post::incrementOrCreate', 'Post'],
        'typo_static_column' => ['Post::incrementOrCreate', 'Post'],
        'typo_instance_attributes' => ['Post::firstOrCreate', 'Post'],
        'typo_new_attributes' => ['Builder::firstOrNew', 'KnownThing'],
        'typo_new_values' => ['Builder::firstOrNew', 'KnownThing'],
        'typo_first_attributes' => ['Builder::firstOrCreate', 'KnownThing'],
        'typo_first_values' => ['Builder::firstOrCreate', 'KnownThing'],
        'typo_create_attributes' => ['Builder::createOrFirst', 'KnownThing'],
        'typo_create_values' => ['Builder::createOrFirst', 'KnownThing'],
        'typo_update_attributes' => ['Builder::updateOrCreate', 'KnownThing'],
        'typo_update_values' => ['Builder::updateOrCreate', 'KnownThing'],
        'typo_increment_attributes' => ['Builder::incrementOrCreate', 'KnownThing'],
        'typo_increment_column' => ['Builder::incrementOrCreate', 'KnownThing'],
        'typo_increment_extra' => ['Builder::incrementOrCreate', 'KnownThing'],
        'typo_relation_attributes' => ['HasMany::updateOrCreate', 'Post'],
        'typo_relation_values' => ['HasMany::updateOrCreate', 'Post'],
        'typo_named_attributes' => ['Builder::updateOrCreate', 'KnownThing'],
        'typo_named_values' => ['Builder::updateOrCreate', 'KnownThing'],
        'typo_beside_closure' => ['Builder::firstOrCreate', 'KnownThing'],
        'typo_create_beside_lookup_override' => ['LookupBuilder::create', 'LookupPost'],
        'typo_builder_beside_model_override' => ['Builder::updateOrCreate', 'OwnLookupPost'],
    ];

    /**
     * UnknownModelAttributeKey: flagged key => "Model::method" the message must start with.
     *
     * @var array<string, string>
     */
    private const EXPECTED_KEY_METHOD_FINDINGS = [
        'typo_original' => 'Item::getOriginal',
        'typo_original_default' => 'Item::getOriginal',
        'typo_dirty' => 'Item::isDirty',
        'typo_dirty_list' => 'Item::isDirty',
        'typo_dirty_variadic' => 'Item::isDirty',
        'typo_clean' => 'Item::isClean',
        'typo_changed' => 'Item::wasChanged',
        'typo_changed_named' => 'Item::wasChanged',
        'typo_nope_count' => 'Item::getOriginal',
        // A relation is never a dirty or original attribute.
        'posts' => 'Item::isDirty',
        'things' => 'DocumentedRelationModel::isDirty',
        // An override only silences the methods that run through it.
        'typo_trait_override_dirty' => 'VirtualReadModel::isDirty',
        'typo_other_hook' => 'CustomDirtyModel::wasChanged',
        'typo_original_on_dirty_model' => 'CustomDirtyModel::getOriginal',
    ];

    /**
     * UnknownModelColumn: flagged column => "Model::method" the message must start with.
     *
     * @var array<string, string>
     */
    private const EXPECTED_COLUMN_LIST_FINDINGS = [
        'typocol_findsole' => 'Post::findSole',
        'typocol_findor' => 'Post::findOr',
        'typocol_first' => 'Post::first',
        'typocol_find' => 'KnownThing::find',
        'typocol_findorfail' => 'KnownThing::findOrFail',
        'typocol_findornew' => 'KnownThing::findOrNew',
        'typocol_findmany' => 'KnownThing::findMany',
        'typocol_firstorfail' => 'KnownThing::firstOrFail',
        'typocol_firstor' => 'KnownThing::firstOr',
        'typocol_sole' => 'KnownThing::sole',
        'typocol_staticget' => 'KnownThing::get',
        'typocol_all' => 'KnownThing::all',
        'typocol_get' => 'KnownThing::get',
        'typocol_paginate' => 'KnownThing::paginate',
        'typocol_simplepaginate' => 'KnownThing::simplePaginate',
        'typocol_cursorpaginate' => 'KnownThing::cursorPaginate',
        'typocol_chain' => 'KnownThing::get',
        'typocol_named' => 'KnownThing::find',
        'typocol_mixed' => 'KnownThing::get',
        'typocol_scoped' => 'TenantPost::get',
        'typocol_unscoped' => 'TenantPost::get',
        'typocol_softdeletes' => 'TenantPost::first',
        'typocol_self' => 'TenantPost::first',
        'typocol_static' => 'TenantPost::first',
    ];

    /**
     * DynamicWhereSchemaColumns: issue types a failed dynamic `where{Column}` resolution surfaces as.
     */
    private const DYNAMIC_WHERE_ISSUES = [
        'UndefinedMagicMethod',
        'MixedMethodCall',
        'MixedReturnStatement',
        'MixedAssignment',
        'InvalidScalarArgument',
        'InvalidArgument',
        'InvalidNamedArgument',
        'ArgumentTypeCoercion',
        'InaccessibleMethod',
        'InvalidReturnType',
        'InvalidReturnStatement',
        'TooManyArguments',
    ];

    /**
     * SuppressScopeUnusedCode: methods Eloquent dispatches indirectly, so each MUST be
     * absent from the report. Covers the trait-hosted forms (the regression) and the direct forms
     * (no-regression controls). `secret` is deliberately NOT here: a private #[Scope] is structurally
     * unflaggable on a Model, so asserting its absence would prove nothing.
     */
    private const DISPATCHED_MARKERS = [
        '::scopeFlagged',         // trait legacy
        '::getComputedAttribute', // trait legacy accessor
        '::bootHasInlineScopes',       // trait boot hook (#1069)
        '::initializeHasInlineScopes', // trait initialize hook (#1069)
        '::scopeArchived',        // direct legacy
        '::getDisplayNameAttribute', // direct legacy accessor
        '::active',               // trait #[Scope]
        '::published',            // direct #[Scope]
    ];

    /** @var array{findings: list<array{type: string, message: string, severity: string, file_name: string, selected_text: string}>, stdout: string, stderr: string}|null */
    private static ?array $run = null;

    #[Test]
    public function unknown_model_attribute_is_reported_through_every_receiver_form_and_stays_silent_on_clean_calls(): void
    {
        $messages = $this->messages($findings = $this->scenarioFindings('UnknownModelAttribute', 'UnknownModelAttribute'));
        $joined = \implode("\n", $messages);

        // One finding per typo'd key, through each of the three Model receiver forms: static::, self::,
        // and a plain external class reference (a name-resolution bug once let `static::`/`self::` bypass
        // the rule). The "clean" call sites and the dynamically declared migration column must stay
        // silent: an exact count proves both that the rule fires and that it does not over-fire.
        $this->assertStringContainsString("'nmae'", $joined, 'static::create() with a typo must be flagged.');
        $this->assertStringContainsString("'unknown_col'", $joined, 'self::create() with a typo must be flagged.');
        $this->assertStringContainsString("'bad_key'", $joined, 'A plain external Model::create() with a typo must be flagged.');
        $this->assertStringNotContainsString("'real_col'", $joined, 'A dynamically declared migration column must not be flagged.');

        // #1679: creation calls on builder and relation receivers. Each `typo_*` key names the
        // receiver::method() and the model the message must carry.
        $expected = self::EXPECTED_CREATION_PATH_FINDINGS;

        // Factory::insert(), Factory::makeMany(), BelongsToMany::forceCreate*() and HasOneOrMany::incrementOrCreate()
        // are absent from older supported Laravel releases, where the call runs through __call() and is declined.
        if (\method_exists(Factory::class, 'insert')) {
            $expected['typo_factory_insert'] = ['ArticleFactory::insert', 'Article'];
        }

        if (\method_exists(BelongsToMany::class, 'forceCreate')) {
            $expected['typo_btm_force'] = ['BelongsToMany::forceCreate', 'Tag'];
            $expected['typo_btm_force_quiet'] = ['BelongsToMany::forceCreateQuietly', 'Tag'];
        }

        if (\method_exists(HasOneOrMany::class, 'incrementOrCreate')) {
            $expected['typo_relation_column'] = ['HasMany::incrementOrCreate', 'Post'];
            $expected['typo_relation_extra'] = ['HasMany::incrementOrCreate', 'Post'];
        }

        if (\method_exists(Factory::class, 'makeMany')) {
            $expected['typo_factory_make_many_fn'] = ['ArticleFactory::makeMany', 'Article'];
        }

        foreach ($expected as $key => [$prefix, $model]) {
            $this->assertMatchesRegularExpression(
                '/^' . \preg_quote($prefix, '/') . '\(\) is assigned an unknown attribute \'' . \preg_quote($key, '/') . '\'\..* of ' . $model . ' — check for a typo\.$/m',
                $joined,
                "'{$key}' must be flagged as {$prefix}() against {$model}.",
            );
        }

        // Receivers/methods the rule must decline: update() bypasses fill(), pivot (second-arg) keys,
        // unresolved templates, ambiguous receivers, unlisted methods all carry a `silent_` prefix.
        $this->assertStringNotContainsString("'custom_fields'", $joined, 'A model with a trait-widened guard must not be flagged.');
        $this->assertStringNotContainsString("'silent_", $joined, 'A declined receiver/method must not be flagged.');

        $this->assertCount(3 + \count($expected), $findings, "Unexpected UnknownModelAttribute finding count, got:\n{$joined}");
        // Experimental mode enforces the rule, so every finding is an error rather than the default info.
        $this->assertSame(\array_fill(0, \count($findings), 'error'), \array_column($findings, 'severity'));
    }

    #[Test]
    public function unknown_model_attribute_is_reported_for_attribute_key_methods_and_stays_silent_on_valid_keys(): void
    {
        $findings = $this->scenarioFindings('UnknownModelAttributeKey', 'UnknownModelAttribute');
        $joined = \implode("\n", $this->messages($findings));

        foreach (self::EXPECTED_KEY_METHOD_FINDINGS as $key => $prefix) {
            $this->assertMatchesRegularExpression(
                '/^' . \preg_quote($prefix, '/') . '\(\) references an unknown attribute \'' . \preg_quote($key, '/') . '\'\. .* — check for a typo\.$/m',
                $joined,
                "'{$key}' must be flagged as {$prefix}().",
            );
        }

        // Valid keys (column, cast, accessors, @property, aggregate, JSON path), declined keys (dotted, falsy,
        // spread or keyed lists, getAttribute() / setAttribute()) and declined receivers (a pivot-carrying
        // intersection, an override) carry no `typo_` prefix.
        foreach (['pivot', 'silent_', 'virtual', 'total', 'display_name', 'score', 'name->nested', 'options.', '0'] as $silent) {
            $this->assertStringNotContainsString("'{$silent}", $joined, "'{$silent}' must not be flagged.");
        }

        $this->assertCount(\count(self::EXPECTED_KEY_METHOD_FINDINGS), $findings, "Unexpected UnknownModelAttribute finding count, got:\n{$joined}");
    }

    #[Test]
    public function unknown_model_attribute_is_reported_for_column_lists_of_reads_chained_from_the_model(): void
    {
        $findings = $this->scenarioFindings('UnknownModelColumn', 'UnknownModelAttribute');
        $joined = \implode("\n", $this->messages($findings));

        foreach (self::EXPECTED_COLUMN_LIST_FINDINGS as $column => $prefix) {
            $this->assertStringContainsString("{$prefix}() selects an unknown attribute '{$column}'.", $joined);
        }

        // Aliases, qualified names, expressions, joins, variables, relations and overrides carry a `silentcol_` literal.
        $this->assertStringNotContainsString('silentcol_', $joined, 'A declined shape must not be flagged.');
        $this->assertCount(\count(self::EXPECTED_COLUMN_LIST_FINDINGS), $findings, "Unexpected UnknownModelAttribute finding count, got:\n{$joined}");
    }

    #[Test]
    public function get_original_is_typed_from_the_attribute_and_stays_mixed_when_not_provable(): void
    {
        // PossiblyNullArgument: an encrypted (mixed) read must not become `mixed|null`.
        $failures = $this->scenarioFindings('UnknownModelAttributeKey', 'CheckType', 'PossiblyNullArgument', 'MixedArgument');

        $this->assertSame([], $this->messages($failures), 'A @psalm-check-type-exact failed, or a read type became mixed|null.');
    }

    #[Test]
    public function undefined_model_relation_reports_invalid_default_relations_and_accepts_inherited_and_trait_methods(): void
    {
        $messages = $this->messages($this->scenarioFindings('UndefinedModelRelationDefaults', 'UndefinedModelRelation'));

        $this->assertCount(6, $messages, \implode("\n", $messages));

        foreach ([
            ['misspelledRelation', 'BadDefaultsModel', 'with'],
            ['misspelledCount', 'BadDefaultsModel', 'withCount'],
            ['childRelation', 'SiblingWithoutInheritedRelation', 'with'],
            ['numericMissing', 'NumericKeyedDefaultsModel', 'with'],
            ['comments  AS  total', 'MalformedAliasModel', 'withCount'],
            // A resolver registered on a subclass does not define the relation for the parent's own `$with`.
            ['childOnlyResolver', 'ResolverParentModel', 'with'],
        ] as [$relation, $model, $property]) {
            $class = 'RelationDefaultsFixture\\Models\\' . $model;
            $this->assertContains("Relation '{$relation}' from {$class}::\${$property} is not defined on {$class}.", $messages);
        }
    }

    #[Test]
    public function autoloading_a_class_named_by_an_analyzed_type_does_not_crash_or_drop_the_plugin(): void
    {
        // Regression guard for `\is_a($class, X::class, true)` on class names from analyzed types
        // (#1253, #1652): it autoloads the class, and a load-time deprecation (`Deprecated*.php`) crashes
        // the whole run or, where caught, drops a cast or the whole plugin, failing a
        // `@psalm-check-type-exact` in the scenario's usage.php. The run-wide crash check is in psalmRun().
        $checkTypeFailures = \array_filter(
            $this->psalmRun()['findings'],
            static fn(array $finding): bool => $finding['type'] === 'CheckType',
        );

        $this->assertSame([], \array_values($checkTypeFailures), 'A @psalm-check-type-exact failed.');
    }

    #[Test]
    public function indirectly_dispatched_eloquent_methods_are_not_reported_but_a_plain_unused_method_is(): void
    {
        // The plain control method is genuinely never called and must stay reported, proving the
        // handler roots indirectly-dispatched methods rather than every method on the model. The exact
        // count also guarantees nothing else leaks.
        $messages = $this->messages($this->scenarioFindings('SuppressScopeUnusedCode', 'PossiblyUnusedMethod', 'UnusedMethod'));
        $joined = \implode("\n", $messages);

        $this->assertCount(1, $messages, "Expected exactly one unused-method finding, got:\n{$joined}");
        $this->assertStringContainsString('TraitScopeModel::helperNonScope', $joined);

        foreach (self::DISPATCHED_MARKERS as $marker) {
            $this->assertStringNotContainsString($marker, $joined, "Indirectly-dispatched method {$marker} must not be reported as unused.");
        }
    }

    #[Test]
    public function dynamic_where_resolves_schema_only_columns_through_every_call_form(): void
    {
        // Static, instance, relation-chain, multi-segment and custom-builder-wins forms; the model has a
        // migration and NO `@property` docblock.
        $findings = $this->scenarioFindings('DynamicWhereSchemaColumns', ...self::DYNAMIC_WHERE_ISSUES);
        $positive = \array_filter($findings, static fn(array $f): bool => \str_ends_with($f['file_name'], '/Positive.php'));

        $this->assertSame([], \array_values($positive), 'Positive.php must report no resolution issues.');
    }

    #[Test]
    public function dynamic_where_still_reports_unknown_and_unreachable_columns(): void
    {
        $findings = $this->scenarioFindings('DynamicWhereSchemaColumns', ...self::DYNAMIC_WHERE_ISSUES);
        $messages = [];
        foreach ($findings as $finding) {
            if (\str_ends_with($finding['file_name'], '/Negative.php')) {
                $messages[] = $finding['type'] . ': ' . $finding['message'];
            }
        }

        $joined = \implode("\n", $messages);

        $this->assertCount(2, \array_filter($messages, static fn(string $m): bool => \str_starts_with($m, 'UndefinedMagicMethod')), $joined);
        // Unknown column, unreachable column, and a related-model union where one alternative lacks the
        // column, or a receiver union with one such alternative: none is claimed, so each returned chain stays mixed.
        $this->assertCount(4, \array_filter($messages, static fn(string $m): bool => \str_starts_with($m, 'MixedReturnStatement')), $joined);
        $this->assertStringContainsString('UndefinedMagicMethod: Magic method DynamicWhereFixture\Models\UserFilter::wherenosuchcolumn', $joined);
        $this->assertStringContainsString('UndefinedMagicMethod: Magic method DynamicWhereFixture\Models\UserFilter::whereline1', $joined);
    }

    #[Test]
    public function unresolvable_appended_attribute_reports_only_the_unbacked_append(): void
    {
        $findings = $this->scenarioFindings('UnresolvableAppendedModelAttribute', 'UnresolvableAppendedModelAttribute');
        $messages = $this->messages($findings);
        $joined = \implode("\n", $messages);

        // Exactly one finding: the unbacked append fires; the accessor-, cast-, trait-cast- (a class cast
        // a trait initializer merges at construction), and hidden-backed controls stay silent.
        $this->assertCount(1, $findings, "Expected exactly one UnresolvableAppendedModelAttribute finding, got:\n{$joined}");
        $this->assertStringContainsString('UnbackedAppendModel', $messages[0]);
        $this->assertStringContainsString("'avatar_url'", $messages[0]);
        $this->assertSame('error', $findings[0]['severity']);

        foreach (['AccessorBackedAppendModel', 'CastBackedAppendModel', 'TraitCastBackedModel', 'HiddenAppendModel'] as $clean) {
            $this->assertStringNotContainsString($clean, $joined, "{$clean} has a backed/hidden append and must not be reported.");
        }
    }

    #[Test]
    public function unconfigured_filesystem_disk_reports_only_unconfigured_disk_names(): void
    {
        // Exact set: each flagged shape (literal, enum case, class constant) fires; the configured
        // disk, falsy, dotted, dynamic, union, int-enum and DI-manager calls stay silent.
        $this->assertEqualsCanonicalizing(
            [
                "Disk 's3-old' is not configured in filesystems.disks",
                "Disk 's3-old' is not configured in filesystems.disks",
                "Disk 'missing-alias' is not configured in filesystems.disks",
                "Disk 'publik' is not configured in filesystems.disks, did you mean 'public'?",
                "Disk 'tenant' is not configured in filesystems.disks",
                "Disk 'legacy' is not configured in filesystems.disks",
                "Disk 'old-archive' is not configured in filesystems.disks",
                "Disk 'old-archive' is not configured in filesystems.disks",
            ],
            $this->messages($this->scenarioFindings('UnconfiguredFilesystemDisk', 'UnconfiguredFilesystemDisk')),
        );
    }

    #[Test]
    public function unregistered_route_name_is_reported_through_every_covered_receiver_and_stays_silent_otherwise(): void
    {
        $findings = $this->scenarioFindings('UnregisteredRouteName', 'UnregisteredRouteName');
        $joined = \implode("\n", $this->messages($findings));

        // 8 positional (route(), to_route(), URL::route/signedRoute/temporarySignedRoute, Redirect::route(),
        // redirect()->route(), url()->route() on the Contracts\UrlGenerator url() returns with no path)
        // + 3 named-argument (route(absolute:, name:) with the name at offset 1, to_route(route:),
        // redirect()->route(route:)) + 2 non-literal names (string-backed enum case, class constant).
        // An exact count proves both full receiver coverage and that the clean, spread and dynamic
        // shapes do not over-fire.
        $this->assertCount(13, $findings, "Expected exactly 13 UnregisteredRouteName findings, got:\n{$joined}");
        $this->assertStringNotContainsString("'dashboard'", $joined);
        $this->assertStringNotContainsString("'posts.show'", $joined);
        $this->assertSame(\array_fill(0, 13, 'error'), \array_column($findings, 'severity'));
    }

    #[Test]
    public function request_user_without_a_guard_may_be_the_model_of_any_guard(): void
    {
        // Only the call with an explicit guard is limited to that guard's model. Not candidates: the model of
        // Laravel's merged `web` guard, which this app does not have (UndefinedClass), and a model that is
        // not Authenticatable (PossiblyUndefinedMethod).
        $this->assertSame(
            ['Cannot resolve types for $user - RequestUserFixture\\Admin|null does not contain RequestUserFixture\\Member'],
            $this->messages($this->scenarioFindings(
                'RequestUserMultiGuard',
                'TypeDoesNotContainType',
                'MixedAssignment',
                'UndefinedClass',
                'PossiblyUndefinedMethod',
            )),
        );
    }

    #[Test]
    public function an_unhandled_request_validate_reports_the_validation_exception(): void
    {
        // Laravel declares Request::validate()/validateWithBag() as `@method` tags backed by macros that throw
        // ValidationException. MacroHandler puts that throw on the pseudo-methods, so under
        // checkForThrowsDocblock only the two calls (Request and FormRequest) with neither @throws nor try/catch report it. validateWithBag()
        // is replaced by the fixture's provider, and a replacement carries no framework guarantee.
        $findings = $this->scenarioFindings('RequestValidateThrows', 'MissingThrowsDocblock');

        $this->assertSame(
            \array_fill(0, 2, 'Illuminate\\Validation\\ValidationException is thrown but not caught - please either catch or add a @throws annotation'),
            $this->messages($findings),
        );
        $this->assertSame(['app/RequestValidateThrows/Callers.php'], \array_values(\array_unique(\array_column($findings, 'file_name'))));
    }

    #[Test]
    public function a_warm_up_failure_reaches_stderr_under_no_progress(): void
    {
        // `--no-progress` selects Psalm's VoidProgress, which turns Progress::write()/warning() into a
        // no-op, so before the fix a warm-up failure looked identical to a clean run. The fix writes to
        // the STDERR constant, which bypasses output buffering, so only a real subprocess can observe it.
        // UnknownModelAttribute/Models/WarmUpCrashModel throws from getTable(). Before
        // ModelPropertyHandler::resolveTableName() caught \Throwable, that also propagated out of
        // registerWriteTypesForColumns() and killed the whole run, which psalmRun() asserts against.
        $stderr = $this->psalmRun()['stderr'];

        $this->assertStringContainsString(
            "Laravel plugin: ModelMetadataRegistry warm-up failed for 'KnownAttributeFixture\\Models\\WarmUpCrashModel'",
            $stderr,
            "The warm-up failure warning must reach stderr even under --no-progress.\nFull stderr:\n{$stderr}",
        );
    }

    #[Test]
    public function infers_native_relation_returns_without_hiding_other_diagnostics(): void
    {
        $subjects = [];
        $docblocks = [];
        foreach ($this->scenarioFindings('RelationReturn', 'MissingTypeArguments') as $finding) {
            $message = $finding['message'];
            $this->assertSame('error', $finding['severity'], $message);
            $this->assertSame(1, \preg_match('/^The type of (.+?) names (\S+) without /', $message, $matches), $message);
            if (\str_starts_with($matches[1], 'what RelationReturnFixture\Book::docblock')) {
                $docblocks[] = [$matches[1], $matches[2], $finding['selected_text']];
            } else {
                $subjects[] = $matches[1];
            }
        }

        $expected = [
            '$alsoBare of RelationReturnFixture\Book::customer',
            'what RelationReturnFixture\Book::staticCustomer returns',
            'what RelationReturnFixture\Book::staticForeign returns',
            'what RelationReturnFixture\Book::instanceForeign returns',
            'what RelationReturnFixture\Book::delegatedForeign returns',
            'what RelationReturnFixture\Book::branchedForeign returns',
            'what RelationReturnFixture\Book::interceptedCustomer returns',
            'what RelationReturnFixture\Book::scopedCustomer returns',
            'what RelationReturnFixture\Book::unresolvedMorph returns',
            'what RelationReturnFixture\Book::dynamicRelated returns',
            'what RelationReturnFixture\Book::dynamicIntermediate returns',
            'what RelationReturnFixture\Book::dynamicPivotTable returns',
            'what RelationReturnFixture\Book::dynamicUsing returns',
            'what RelationReturnFixture\Book::dynamicAccessor returns',
            'what RelationReturnFixture\Book::outerDynamicMutators returns',
            'what RelationReturnFixture\Book::delegatedDynamicAccessor returns',
            'what RelationReturnFixture\Book::knownAccessorOnly returns',
            'what RelationReturnFixture\Book::branchedDynamicAccessor returns',
            'what RelationReturnFixture\Book::superclass returns',
            'what RelationReturnFixture\Book::differentRelation returns',
            'what RelationReturnFixture\Book::union returns',
            'what RelationReturnFixture\Book::collection returns',
            'what RelationReturnFixture\Book::cyclicPublisher returns',
            'what RelationReturnFixture\Book::branchedUnregisteredPublisher returns',
            'what RelationReturnFixture\BookEdition::unregisteredCustomer returns',
            'what RelationReturnFixture\BookEdition::unregisteredPublisher returns',
            'what RelationReturnFixture\BookEdition::reshapedProperty returns',
            'what RelationReturnFixture\BookEdition::lateBoundVolumes returns',
            'what RelationReturnFixture\BookEdition::cyclicPublisher returns',
            'what RelationReturnFixture\BookEdition::nullableProperty returns',
            'what RelationReturnFixture\BookEdition::unionProperty returns',
            'what RelationReturnFixture\BookEdition::interfaceProperty returns',
            'what RelationReturnFixture\BookEdition::openProperty returns',
            'what RelationReturnFixture\BookEdition::staticProperty returns',
            'what RelationReturnFixture\BookEdition::conflictingProperty returns',
            'what RelationReturnFixture\BookEdition::nullableTarget returns',
            'what RelationReturnFixture\BookEdition::staticTarget returns',
            'what RelationReturnFixture\BookEdition::protectedTarget returns',
            'what RelationReturnFixture\BookEdition::privateTarget returns',
            'what RelationReturnFixture\BookEdition::magicTarget returns',
            'what RelationReturnFixture\BookEdition::dynamicTarget returns',
            'what RelationReturnFixture\BookEdition::dynamicProperty returns',
            'what RelationReturnFixture\BookEdition::uncertainPivot returns',
            'what RelationReturnFixture\BookEdition::declaredPivot returns',
            'what RelationReturnFixture\BookEdition::aliasedDeclaredPivot returns',
            'what RelationReturnFixture\BookEdition::uncertainThrough returns',
            'what RelationReturnFixture\BookEdition::foreignTarget returns',
            'what RelationReturnFixture\BookEdition::differentOwners returns',
            'what RelationReturnFixture\OpenTargetBook::lexicallyPrivatePublisher returns',
            'what RelationReturnFixture\SharedRelations::mixedFirst returns',
            'what RelationReturnFixture\SharedRelations::mixedSecond returns',
            'what RelationReturnFixture\SharedRelations::adaptedCustomer returns',
            'what RelationReturnFixture\NonModelHostedRelation::nonModelCustomer returns',
            'what RelationReturnFixture\UnregisteredHostedRelation::unregisteredCustomer returns',
            'what UnregisteredRelationFixture\Unregistered::customer returns',
            'what UnregisteredRelationFixture\ForeignRelation::customer returns',
            'what UnregisteredRelationFixture\bareCollection returns',
            'RelationReturnFixture\Book::$bareProperty',
        ];

        $this->assertEqualsCanonicalizing($expected, $subjects);
        $this->assertEqualsCanonicalizing([
            ['what RelationReturnFixture\Book::docblockWrittenNonNull returns', 'Illuminate\Database\Eloquent\Relations\BelongsTo', 'BelongsTo'],
            ['what RelationReturnFixture\Book::docblockWrittenNullable returns', 'Illuminate\Database\Eloquent\Relations\BelongsTo', 'BelongsTo|null'],
            ['what RelationReturnFixture\Book::docblockNested returns', 'Illuminate\Database\Eloquent\Relations\BelongsTo', 'BelongsTo<BelongsTo, Collection>'],
            ['what RelationReturnFixture\Book::docblockNested returns', 'Illuminate\Support\Collection', 'BelongsTo<BelongsTo, Collection>'],
            ['what RelationReturnFixture\Book::docblockConflict returns', 'Illuminate\Database\Eloquent\Relations\HasOne', 'HasOne'],
            ['what RelationReturnFixture\Book::docblockTypeAlias returns', 'Illuminate\Database\Eloquent\Relations\BelongsTo', 'BareRelation'],
            ['what RelationReturnFixture\Book::docblockUnresolved returns', 'Illuminate\Database\Eloquent\Relations\BelongsTo', 'BelongsTo'],
        ], $docblocks);
        $this->assertSame([], $this->scenarioFindings('RelationReturn', 'CheckType'));
        $this->assertEqualsCanonicalizing(
            [
                '$branchedPivot: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Customer, RelationReturnFixture\Book, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed}, \'pivot\'>',
                '$ranked: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Customer, RelationReturnFixture\Book, Illuminate\Database\Eloquent\Relations\Pivot&object{role:int}, \'pivot\'>',
                '$aliasedRanked: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Customer, RelationReturnFixture\Book, Illuminate\Database\Eloquent\Relations\Pivot&object{role:int}, \'pivot\'>',
                '$declared: Illuminate\Database\Eloquent\Relations\BelongsToMany<Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Relations\Pivot, string>',
                '$aliasedDeclared: Illuminate\Database\Eloquent\Relations\BelongsToMany<Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Relations\Pivot, string>',
                '$shaped: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Customer, RelationReturnFixture\Book, Illuminate\Database\Eloquent\Relations\Pivot&object{role:int}, \'pivot\'>',
                '$reshaped: Illuminate\Database\Eloquent\Relations\BelongsToMany<Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Relations\Pivot, string>',
                '$resharedRanked: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Customer, RelationReturnFixture\Book, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed}, \'pivot\'>',
            ],
            $this->messages($this->scenarioFindings('RelationReturn', 'Trace')),
        );
        $this->assertSame(
            ['Argument 1 of array_key_exists expects array-key, but stdClass provided'],
            $this->messages($this->scenarioFindings('RelationReturn', 'InvalidArgument')),
        );
        $this->assertSame([], $this->scenarioFindings('RelationReturn', 'ArgumentTypeCoercion'));
    }

    /**
     * @param string ...$types issue types to keep
     * @return list<array{type: string, message: string, severity: string, file_name: string, selected_text: string}>
     */
    private function scenarioFindings(string $scenario, string ...$types): array
    {
        return \array_values(\array_filter(
            $this->psalmRun()['findings'],
            static fn(array $finding): bool => \str_starts_with($finding['file_name'], "app/{$scenario}/")
                && \in_array($finding['type'], $types, true),
        ));
    }

    /**
     * @param list<array{type: string, message: string, severity: string, file_name: string, selected_text: string}> $findings
     * @return list<string>
     */
    private function messages(array $findings): array
    {
        return \array_column($findings, 'message');
    }

    /**
     * @return array{findings: list<array{type: string, message: string, severity: string, file_name: string, selected_text: string}>, stdout: string, stderr: string}
     */
    private function psalmRun(): array
    {
        if (self::$run !== null) {
            return self::$run;
        }

        $projectRoot = \dirname(__DIR__, 3);
        $psalmBinary = $projectRoot . '/vendor/bin/psalm';

        $this->assertFileExists($psalmBinary, 'Psalm binary not found, run composer install.');

        $cacheDir = \sys_get_temp_dir() . '/psalm-laravel-emission-app-' . \bin2hex(\random_bytes(6));
        $process = new Process(
            [\PHP_BINARY, $psalmBinary, '-c', 'psalm.xml', '--no-cache', '--threads=1', '--scan-threads=1', '--no-progress', '--show-info=true', '--output-format=json'],
            __DIR__ . '/Fixtures/EmissionApp',
            ['XDG_CACHE_HOME' => $cacheDir, 'TMPDIR' => $cacheDir . '/'],
        );
        $process->setTimeout(300);

        try {
            // Psalm exits non-zero when it reports issues; that is expected here, so do not mustRun().
            $process->run();
        } finally {
            (new Filesystem())->deleteDirectory($cacheDir);
        }

        $stdout = $process->getOutput();
        $stderr = $process->getErrorOutput();

        foreach (['crashed due to an uncaught Throwable', 'Uncaught'] as $crashMarker) {
            $this->assertStringNotContainsString($crashMarker, $stdout . "\n" . $stderr, "Psalm crashed instead of completing analysis.\nstdout:\n{$stdout}\nstderr:\n{$stderr}");
        }

        $decoded = \json_decode($stdout, true);
        $this->assertIsArray($decoded, "Psalm did not return a JSON array, analysis likely crashed.\nstdout:\n{$stdout}\nstderr:\n{$stderr}");

        $findings = [];
        foreach ($decoded as $finding) {
            if (\is_array($finding) && isset($finding['type'], $finding['message'], $finding['severity'], $finding['file_name'], $finding['selected_text'])) {
                $findings[] = [
                    'type' => (string) $finding['type'],
                    'message' => (string) $finding['message'],
                    'severity' => (string) $finding['severity'],
                    'file_name' => (string) $finding['file_name'],
                    'selected_text' => (string) $finding['selected_text'],
                ];
            }
        }

        return self::$run = ['findings' => $findings, 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
