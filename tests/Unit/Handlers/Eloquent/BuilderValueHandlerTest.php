<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent;

use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\Codebase;
use Psalm\Internal\Codebase\ClassLikes;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\LaravelPlugin\Handlers\Eloquent\BuilderValueHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\AccessorInfo;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\CastInfo;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\CastShape;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ColumnInfo;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\LegacyAccessorInfo;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistryBuilder;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\PrimaryKeyInfo;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\PrimaryKeyType;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\TableSchema;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\TraitFlags;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumn;
use Psalm\Progress\VoidProgress;
use Psalm\Storage\MethodStorage;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;
use Tests\Psalm\LaravelPlugin\Unit\Fixtures\Enums\SerializedIntStatus;
use Tests\Psalm\LaravelPlugin\Unit\Util\Ast\Concerns\InitializesPsalmConfigSingleton;

/**
 * The migration-schema, cast and accessor tiers of `value()`/`valueOrFail()`/`soleValue()`. They can't be a
 * `.phpt`: the type-test harness runs no migrations, so `App\Models\*` fixtures have empty schemas there (see
 * {@see \Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Support\ModelPropertyResolverPluckSchemaTest}).
 */
#[CoversClass(BuilderValueHandler::class)]
final class BuilderValueHandlerTest extends TestCase
{
    use InitializesPsalmConfigSingleton;

    private ClassLikeStorageProvider $classLikeStorageProvider;

    private Codebase $codebase;

    #[\Override]
    protected function setUp(): void
    {
        ModelMetadataRegistryBuilder::reset();

        $this->classLikeStorageProvider = new ClassLikeStorageProvider();
        $this->classLikeStorageProvider->create(WorkOrder::class)->parent_classes = ['illuminate\database\eloquent\model' => Model::class];
        $this->classLikeStorageProvider->create(Vehicle::class)->parent_classes = ['illuminate\database\eloquent\model' => Model::class];

        $this->codebase = $this->makeCodebase();
    }

    #[\Override]
    protected function tearDown(): void
    {
        ModelMetadataRegistryBuilder::reset();
    }

    #[Test]
    public function schema_column_types_an_annotation_less_model_and_keeps_nullability(): void
    {
        $this->override(columns: [
            'provider' => $this->col('provider', SchemaColumn::TYPE_STRING),
            'notes' => $this->col('notes', SchemaColumn::TYPE_STRING, nullable: true),
        ]);

        $this->assertSame('string', $this->read('provider'));
        $this->assertSame('null|string', $this->read('notes'));
    }

    #[Test]
    public function cast_wins_over_the_raw_schema_type(): void
    {
        $this->override(
            columns: ['status' => $this->col('status', SchemaColumn::TYPE_INT)],
            casts: [
                'status' => new CastInfo(
                    'status',
                    CastShape::BackedEnum,
                    SerializedIntStatus::class,
                    new Union([new TNamedObject(SerializedIntStatus::class)]),
                    null,
                ),
            ],
        );

        $this->assertSame(SerializedIntStatus::class, $this->read('status'));
    }

    #[Test]
    public function accessor_wins_over_cast_and_schema_and_late_static_becomes_the_model(): void
    {
        $this->override(
            columns: ['name' => $this->col('name', SchemaColumn::TYPE_STRING)],
            accessors: [
                'name' => new LegacyAccessorInfo('name', Type::getInt(), new MethodStorage()),
                'parent' => new LegacyAccessorInfo('parent', new Union([new TNamedObject('static')]), new MethodStorage()),
            ],
        );

        $this->assertSame('int', $this->read('name'));
        $this->assertSame(WorkOrder::class, $this->read('parent'));
    }

    #[Test]
    public function property_annotation_wins_over_accessor_and_schema(): void
    {
        $this->classLikeStorageProvider->get(WorkOrder::class)->pseudo_property_get_types['$name'] = Type::getFloat();
        $this->override(
            columns: ['name' => $this->col('name', SchemaColumn::TYPE_STRING)],
            accessors: ['name' => new LegacyAccessorInfo('name', Type::getInt(), new MethodStorage())],
        );

        $this->assertSame('float', $this->read('name'));
    }

    #[Test]
    public function mixed_accessor_and_unknown_column_decline(): void
    {
        $this->override(
            columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_STRING)],
            accessors: ['data' => new LegacyAccessorInfo('data', Type::getMixed(), new MethodStorage())],
        );

        $this->assertNull($this->read('data'));
        $this->assertNull($this->read('missing'));
    }

    #[Test]
    public function incomplete_method_inventory_declines_because_it_could_hide_an_accessor(): void
    {
        $this->override(
            columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_STRING)],
            completeSections: ModelMetadata::ALL_SECTIONS & ~ModelMetadata::SECTION_METHODS,
        );

        $this->assertNull($this->read('provider'));
    }

    #[Test]
    public function column_prefix_must_be_the_models_own_table(): void
    {
        $this->override(columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_STRING)]);

        $this->assertSame('string', $this->read('work_orders.provider'));
        $this->assertNull($this->read('other.provider'));
        $this->assertNull($this->read('Work_Orders.provider'));
        $this->assertNull($this->read('work_orders.'));
        $this->assertNull($this->read('.provider'));
    }

    #[Test]
    public function a_spaced_column_name_resolves_but_an_alias_or_json_selector_declines(): void
    {
        $this->override(columns: [
            'order total' => $this->col('order total', SchemaColumn::TYPE_INT),
            'label as alias' => $this->col('label as alias', SchemaColumn::TYPE_STRING),
            'meta->name' => $this->col('meta->name', SchemaColumn::TYPE_STRING),
        ]);

        $this->assertSame('int', $this->read('order total'));
        $this->assertNull($this->read('label as alias'));
        $this->assertNull($this->read('label AS alias'));
        $this->assertNull($this->read('meta->name'));
    }

    #[Test]
    public function column_prefix_declines_when_the_table_is_unknown(): void
    {
        $this->override(columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_STRING)], table: null);

        $this->assertSame('string', $this->read('provider'));
        $this->assertNull($this->read('work_orders.provider'));
    }

    #[Test]
    public function value_of_models_combines_their_different_types(): void
    {
        $this->override(columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_STRING)]);
        $this->override(columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_INT)], model: Vehicle::class);

        $result = BuilderValueHandler::resolveReadType($this->codebase, [WorkOrder::class, Vehicle::class], 'value', 'provider');

        $this->assertSame('int|string', (string) $result);
    }

    #[Test]
    public function any_unresolved_model_declines_the_whole_union(): void
    {
        $this->override(columns: ['provider' => $this->col('provider', SchemaColumn::TYPE_STRING)]);
        $this->override(columns: [], model: Vehicle::class);

        $this->assertNull(BuilderValueHandler::resolveReadType($this->codebase, [WorkOrder::class, Vehicle::class], 'value', 'provider'));
    }

    private function read(string $column): ?string
    {
        $result = BuilderValueHandler::resolveReadType($this->codebase, [WorkOrder::class], 'value', $column);

        return $result instanceof Union ? (string) $result : null;
    }

    /** @param non-empty-string $type */
    private function col(string $name, string $type, bool $nullable = false): ColumnInfo
    {
        return new ColumnInfo($name, $type, $nullable, hasDefault: false);
    }

    /**
     * @param array<non-empty-string, ColumnInfo> $columns
     * @param array<non-empty-string, CastInfo> $casts
     * @param array<non-empty-lowercase-string, AccessorInfo> $accessors
     * @param class-string<Model> $model
     */
    private function override(
        array $columns,
        array $casts = [],
        array $accessors = [],
        ?string $table = 'work_orders',
        int $completeSections = ModelMetadata::ALL_SECTIONS,
        string $model = WorkOrder::class,
    ): void {
        $metadata = new ModelMetadata(
            fqcn: $model,
            primaryKey: new PrimaryKeyInfo('id', PrimaryKeyType::Integer, incrementing: true, uuidColumns: []),
            traits: new TraitFlags(
                hasSoftDeletes: false,
                hasUuids: false,
                hasUlids: false,
                hasFactory: false,
                hasApiTokens: false,
                hasNotifications: false,
                hasGlobalScopes: false,
                usesTimestamps: true,
            ),
            fillable: [],
            guarded: [],
            appends: [],
            with: [],
            withCount: [],
            hidden: [],
            visible: [],
            connection: null,
            morphAlias: null,
            table: $table,
            customBuilder: null,
            customCollection: null,
            schemaData: new TableSchema($columns),
            castsData: $casts,
            accessorsData: $accessors,
            mutatorsData: [],
            scopesData: [],
            relationsData: [],
            knownPropertiesData: [],
            completeSections: $completeSections,
        );

        ModelMetadataRegistryBuilder::overrideForTesting($model, $metadata);
    }

    private function makeCodebase(): Codebase
    {
        $codebase = (new \ReflectionClass(Codebase::class))->newInstanceWithoutConstructor();
        $codebase->classlike_storage_provider = $this->classLikeStorageProvider;
        $codebase->classlikes = (new \ReflectionClass(ClassLikes::class))->newInstanceWithoutConstructor();

        // $progress is declared protected(set) readonly in Psalm 7 — bypass via reflection.
        (new \ReflectionProperty(Codebase::class, 'progress'))->setValue($codebase, new VoidProgress());

        return $codebase;
    }
}
