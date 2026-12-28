<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent;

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
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;
use Tests\Psalm\LaravelPlugin\Unit\Fixtures\Enums\SerializedIntStatus;
use Tests\Psalm\LaravelPlugin\Unit\Util\Ast\Concerns\InitializesPsalmConfigSingleton;

/**
 * The schema, cast and accessor types `value()`, `valueOrFail()` and `soleValue()` read. Not a type test: the type-test harness runs no migrations, so `App\Models\*` fixtures have empty schemas there (see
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
        $storage = $this->classLikeStorageProvider->create(WorkOrder::class);
        $storage->parent_class = Model::class;
        $storage->parent_classes = ['illuminate\database\eloquent\model' => Model::class];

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
    public function self_parent_and_template_types_decline_at_any_depth(): void
    {
        $this->override(accessors: [
            'origin' => new LegacyAccessorInfo('origin', new Union([new TNamedObject('self')]), new MethodStorage()),
            'ancestors' => new LegacyAccessorInfo('ancestors', Type::getList(new Union([new TNamedObject('parent')])), new MethodStorage()),
            'items' => new LegacyAccessorInfo(
                'items',
                Type::getList(new Union([new TTemplateParam('T', Type::getMixed(), WorkOrder::class)])),
                new MethodStorage(),
            ),
        ]);

        $this->assertNull($this->read('origin'));
        $this->assertNull($this->read('ancestors'));
        $this->assertNull($this->read('items'));
    }

    private function read(string $column): ?string
    {
        $result = BuilderValueHandler::attributeType($this->codebase, WorkOrder::class, $column);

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
     */
    private function override(
        array $columns = [],
        array $casts = [],
        array $accessors = [],
    ): void {
        $metadata = new ModelMetadata(
            fqcn: WorkOrder::class,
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
            customBuilder: null,
            customCollection: null,
            schemaData: new TableSchema($columns),
            castsData: $casts,
            accessorsData: $accessors,
            mutatorsData: [],
            scopesData: [],
            relationsData: [],
            knownPropertiesData: [],
            completeSections: ModelMetadata::ALL_SECTIONS,
        );

        ModelMetadataRegistryBuilder::overrideForTesting(WorkOrder::class, $metadata);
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
