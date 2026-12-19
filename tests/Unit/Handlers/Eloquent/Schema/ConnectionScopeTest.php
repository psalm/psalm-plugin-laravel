<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaTable;

/**
 * Tables are kept per connection: an operation on one connection never removes a table or column
 * proven to be another connection's, and a reader never comes back empty while a copy exists.
 * larastan/larastan#2550.
 */
#[CoversClass(SchemaAggregator::class)]
final class ConnectionScopeTest extends AbstractSchemaAggregatorTestCase
{
    private const HEADER = <<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        PHP;

    #[Test]
    public function a_table_moved_to_its_own_connection_survives_a_plain_drop(): void
    {
        $schema = new SchemaAggregator();
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('subcontract_agreements', function (Blueprint $table): void {
                        $table->id();
                        $table->uuid('uuid');
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('subcontract_agreements')->create('subcontract_agreements', function (Blueprint $table): void {
                        $table->id();
                        $table->uuid('uuid');
                        $table->unsignedTinyInteger('version');
                        $table->string('status');
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::dropIfExists('subcontract_agreements');
                }
            };
            PHP);

        $this->assertArrayNotHasKey('subcontract_agreements', $schema->tables);
        $this->assertSame(['id', 'uuid', 'version', 'status'], self::columns($schema->findTable('subcontract_agreements', 'subcontract_agreements')));
    }

    #[Test]
    public function drop_rename_and_table_on_another_named_connection_leave_the_table_alone(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('a')->create('dropped', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('a')->create('renamed', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('a')->create('blueprint_renamed', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('a')->create('altered', function (Blueprint $table): void {
                        $table->id();
                    });

                    Schema::connection('b')->dropIfExists('dropped');
                    Schema::connection('b')->rename('renamed', 'renamed_on_b');
                    Schema::connection('b')->table('blueprint_renamed', function (Blueprint $table): void {
                        $table->rename('blueprint_renamed_on_b');
                    });
                    Schema::connection('b')->table('altered', function (Blueprint $table): void {
                        $table->string('only_on_b');
                    });
                }
            };
            PHP);

        $this->assertSame(['id'], self::columns($schema->findTable('a', 'dropped')));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'renamed')));
        $this->assertNull($schema->findTable('a', 'renamed_on_b'));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'blueprint_renamed')));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'altered')));
        // b never had `altered`: its copy starts from what b's readers saw (a's table), then b's call applies.
        $this->assertSame(['id', 'only_on_b'], self::columns($schema->findTable('b', 'altered')));
    }

    #[Test]
    public function a_migration_connection_property_scopes_its_plain_calls(): void
    {
        $schema = new SchemaAggregator();
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                protected $connection = 'logs';

                public function up(): void
                {
                    Schema::create('api_logs', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection(null)->table('api_logs', function (Blueprint $table): void {
                        $table->string('path');
                    });
                    $schema = Schema::connection($this->getConnection());
                    $schema->table('api_logs', function (Blueprint $table): void {
                        $table->integer('duration');
                    });
                    Schema::connection($this->connection)->create('user_logs', function (Blueprint $table): void {
                        $table->id();
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::dropIfExists('api_logs');
                }
            };
            PHP);

        $this->assertSame(['id', 'path', 'duration'], self::columns($schema->findTable('logs', 'api_logs')));
        $this->assertSame(['id'], self::columns($schema->findTable('logs', 'user_logs')));
        $this->assertArrayNotHasKey('api_logs', $schema->tables);
        $this->assertArrayNotHasKey('user_logs', $schema->tables);
    }

    #[Test]
    public function connection_names_are_normalized_like_laravel_does(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('events', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('123')->create('metrics', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::table('metrics', function (Blueprint $table): void {
                        $table->string('payload');
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                protected $connection = 'logs::write';

                public function up(): void
                {
                    Schema::connection('logs::read')->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, <<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration as BaseMigration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends BaseMigration {
                protected $connection = 'logs';

                public function up(): void
                {
                    Schema::create('aliased_parent', function (Blueprint $table): void {
                        $table->id();
                    });
                }
            };
            PHP);

        // A numeric name would be an int array key: it is unknown, so the table lands on the default connection.
        $this->assertSame(['id', 'payload'], self::columns($schema->tables['metrics'] ?? null));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('logs::write', 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('logs', 'events')));
        $this->assertSame(['id'], self::columns($schema->findTable('logs', 'aliased_parent')));
        $this->assertArrayNotHasKey('aliased_parent', $schema->tables);
    }

    #[Test]
    public function unknown_connections_act_like_todays_single_map_for_a_single_copy(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection(config('activitylog.database_connection'))->create('activity_log', function (Blueprint $table): void {
                        $table->id();
                    });

                    Schema::connection('logs')->create('user_logs', function (Blueprint $table): void {
                        $table->id();
                        $table->string('legacy');
                    });
                    Schema::connection($this->connectionName)->table('user_logs', function (Blueprint $table): void {
                        $table->string('added_by_unknown');
                        $table->dropColumn('legacy');
                    });

                    Schema::connection('logs')->create('recreated', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection($this->connectionName)->create('recreated', function (Blueprint $table): void {
                        $table->string('uuid');
                    });

                    Schema::connection('logs')->create('dropped', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection($this->connectionName)->dropIfExists('dropped');
                }
            };
            PHP);

        $this->assertArrayHasKey('activity_log', $schema->tables);
        $this->assertSame(['id'], self::columns($schema->findTable('logs', 'activity_log')));
        $this->assertSame(['id', 'added_by_unknown'], self::columns($schema->findTable('logs', 'user_logs')));
        // An unknown create lands on the default connection and never erases the copy it may not have hit.
        $this->assertSame(['uuid'], self::columns($schema->tables['recreated'] ?? null));
        $this->assertSame(['id', 'uuid'], self::columns($schema->findTable('logs', 'recreated')));
        $this->assertNull($schema->findTable('logs', 'dropped'));
    }

    /** @return iterable<string, array{string}> */
    public static function unknownClassConnections(): iterable
    {
        yield 'custom base class' => [<<<'PHP'
            return new class extends \App\Database\TenantMigration {
                protected $connection = 'other';
            PHP];

        yield 'overridden getConnection()' => [<<<'PHP'
            return new class extends Migration {
                protected $connection = 'other';

                public function getConnection(): ?string
                {
                    return config('tenant.connection');
                }
            PHP];

        yield 'constructor' => [<<<'PHP'
            return new class extends Migration {
                protected $connection = 'other';

                public function __construct()
                {
                    $this->connection = config('tenant.connection');
                }
            PHP];

        yield 'trait' => [<<<'PHP'
            return new class extends Migration {
                use \App\Database\UsesTenantConnection;

                protected $connection = 'other';
            PHP];

        yield 'assigned $this->connection' => [<<<'PHP'
            return new class extends Migration {
                protected $connection = 'other';

                public function before(): void
                {
                    $this->connection = config('tenant.connection');
                }
            PHP];
    }

    #[Test]
    #[DataProvider('unknownClassConnections')]
    public function a_migration_whose_connection_may_change_is_unknown(string $classOpening): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('tenant')->create('single', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('a')->create('double', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('b')->create('double', function (Blueprint $table): void {
                        $table->id();
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . $classOpening . <<<'PHP'

                public function up(): void
                {
                    Schema::dropIfExists('single');
                    Schema::connection($this->connection)->dropIfExists('double');
                }
            };
            PHP);

        // Unknown: the only copy of `single` is removed (a default or `other` drop would keep it), and with two
        // copies of `double` the drop's target is unproven, so both stay.
        $this->assertNull($schema->findTable('tenant', 'single'));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'double')));
        $this->assertSame(['id'], self::columns($schema->findTable('b', 'double')));
    }

    #[Test]
    public function a_named_connection_may_be_the_default_one(): void
    {
        // larastan/larastan#2563 review: with DB_CONNECTION=mysql, `users.name` exists, so it must here too.
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('users', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('mysql')->table('users', function (Blueprint $table): void {
                        $table->string('name');
                    });

                    Schema::connection('mysql')->create('posts', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::table('posts', function (Blueprint $table): void {
                        $table->string('title');
                    });
                }
            };
            PHP);

        $this->assertSame(['id', 'name'], self::columns($schema->tables['users'] ?? null));
        $this->assertSame(['id', 'name'], self::columns($schema->findTable('mysql', 'users')));
        $this->assertSame(['id', 'title'], self::columns($schema->findTable(null, 'posts')));
        $this->assertSame(['id', 'title'], self::columns($schema->findTable('mysql', 'posts')));
    }

    #[Test]
    public function a_create_reaches_every_copy_a_drop_left_behind(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('mysql')->create('posts', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::dropIfExists('posts');
                    Schema::create('posts', function (Blueprint $table): void {
                        $table->id();
                        $table->string('title');
                    });

                    Schema::create('users', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('mysql')->dropIfExists('users');
                    Schema::connection('mysql')->create('users', function (Blueprint $table): void {
                        $table->id();
                        $table->string('name');
                    });
                }
            };
            PHP);

        // Either connection may be the default one, so the re-create may have replaced the copy the drop kept.
        $this->assertSame(['id', 'title'], self::columns($schema->findTable('mysql', 'posts')));
        $this->assertSame(['id', 'name'], self::columns($schema->findTable(null, 'users')));
    }

    #[Test]
    public function a_reader_falls_back_to_the_union_of_the_copies(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('a')->create('events', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('b')->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });
                }
            };
            PHP);

        $this->assertSame(['id'], self::columns($schema->findTable('a', 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('b', 'events')));
        // Psalm seals model properties: a missing or smaller table would report valid columns.
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable(null, 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable(false, 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('c', 'events')));
    }

    #[Test]
    public function calls_that_may_hit_several_copies_only_add_columns(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('a')->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });
                    Schema::connection('b')->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });

                    Schema::table('events', function (Blueprint $table): void {
                        $table->string('name');
                        $table->renameColumn('payload', 'body');
                    });
                    Schema::dropColumns('events', ['id']);

                    Schema::connection(config('x'))->dropColumns('events', ['payload']);
                    Schema::connection(config('x'))->dropIfExists('events');
                    Schema::connection(config('x'))->create('events', function (Blueprint $table): void {
                        $table->uuid('uuid');
                    });
                }
            };
            PHP);

        $this->assertSame(['id', 'name', 'body', 'payload', 'uuid'], self::columns($schema->findTable('a', 'events')));
        $this->assertSame(['id', 'name', 'body', 'payload', 'uuid'], self::columns($schema->findTable('b', 'events')));
        $this->assertSame(['uuid'], self::columns($schema->tables['events'] ?? null));
    }

    #[Test]
    public function a_rename_onto_a_table_its_readers_see_keeps_both_tables_columns(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });
                    Schema::connection('logs')->create('legacy', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('logs')->create('older', function (Blueprint $table): void {
                        $table->id();
                    });

                    if (!Schema::connection('logs')->hasTable('events')) {
                        Schema::connection('logs')->rename('legacy', 'events');
                        Schema::connection('logs')->table('older', function (Blueprint $table): void {
                            $table->rename('events');
                        });
                    }
                }
            };
            PHP);

        // `logs` may be the default connection, where the guard skips the rename: a smaller moved source must
        // not shadow the default `events`, nor lose its own columns.
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('logs', 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->tables['events'] ?? null));
    }

    #[Test]
    public function a_guarded_rename_to_the_same_name_keeps_the_only_copy(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });

                    if (!Schema::hasTable('events')) {
                        Schema::rename('events', 'events');
                        Schema::table('events', function (Blueprint $table): void {
                            $table->rename('events');
                        });
                    }
                }
            };
            PHP);

        $this->assertSame(['id', 'payload'], self::columns($schema->tables['events'] ?? null));
    }

    #[Test]
    public function a_rename_over_several_copies_moves_each_of_them(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('b')->create('events', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('a')->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });
                    Schema::connection('b')->create('items', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('a')->create('items', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });

                    Schema::rename('events', 'logged');
                    Schema::table('items', function (Blueprint $table): void {
                        $table->rename('archived');
                    });
                }
            };
            PHP);

        foreach (['logged', 'archived'] as $name) {
            $this->assertSame(['id', 'payload'], self::columns($schema->findTable(null, $name)), $name);
            $this->assertSame(['id', 'payload'], self::columns($schema->findTable(false, $name)), $name);
            $this->assertSame(['id', 'payload'], self::columns($schema->findTable('a', $name)), $name);
        }
    }

    #[Test]
    public function a_rename_on_one_named_connection_never_vetoes_another(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('a')->create('legacy', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('b')->create('legacy', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });

                    Schema::connection('a')->rename('legacy', 'events');
                    Schema::connection('b')->rename('legacy', 'events');
                }
            };
            PHP);

        $this->assertSame(['id'], self::columns($schema->findTable('a', 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('b', 'events')));
    }

    #[Test]
    public function a_guarded_rename_never_installs_the_source_over_a_target_an_alias_copy_sees(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('legacy', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::create('older', function (Blueprint $table): void {
                        $table->id();
                    });

                    $logs = Schema::connection('logs');
                    $logs->create('legacy', function (Blueprint $table): void {
                        $table->id();
                    });
                    $logs->create('older', function (Blueprint $table): void {
                        $table->id();
                    });
                    $logs->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('payload');
                    });

                    if (!$logs->hasTable('events')) {
                        $logs->rename('legacy', 'events');
                        $logs->table('older', function (Blueprint $table): void {
                            $table->rename('events');
                        });
                    }
                }
            };
            PHP);

        // `logs` may be the default connection, where the guard skips both renames.
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable(null, 'events')));
        $this->assertSame(['id', 'payload'], self::columns($schema->findTable('logs', 'events')));
        $this->assertSame(['id'], self::columns($schema->tables['legacy'] ?? null));
        $this->assertSame(['id'], self::columns($schema->tables['older'] ?? null));
    }

    #[Test]
    public function numeric_column_names_survive_an_additive_restore(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('metrics', function (Blueprint $table): void {
                        $table->id();
                        $table->integer('2024');
                    });
                    Schema::connection('logs')->create('metrics', function (Blueprint $table): void {
                        $table->id();
                        $table->integer('2024');
                    });
                    Schema::connection('logs')->table('metrics', function (Blueprint $table): void {
                        $table->renameColumn('2024', 'year_2024');
                    });

                    Schema::create('totals', function (Blueprint $table): void {
                        $table->integer('2024');
                    });
                    Schema::connection('logs')->create('totals', function (Blueprint $table): void {
                        $table->integer('2024');
                    });
                    Schema::connection('logs')->rename('totals', 'sums');
                }
            };
            PHP);

        $this->assertSame(['id', 'year_2024'], self::columns($schema->findTable('logs', 'metrics')));
        // The default copy may be another database: it keeps `2024` and gains `year_2024`.
        $this->assertSame('2024', $schema->tables['metrics']->columns['2024']->name ?? null);
        $this->assertArrayHasKey('year_2024', $schema->tables['metrics']->columns ?? []);
        $this->assertSame('2024', $schema->tables['totals']->columns['2024']->name ?? null);
        $this->assertSame('2024', $schema->findTable('logs', 'sums')?->columns['2024']->name);
    }

    #[Test]
    public function a_rebuild_onto_a_kept_default_copy_keeps_the_new_columns(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('posts', function (Blueprint $table): void {
                        $table->id();
                        $table->string('title');
                    });

                    Schema::connection('mysql')->create('posts_new', function (Blueprint $table): void {
                        $table->id();
                        $table->string('title');
                        $table->text('body');
                    });
                    Schema::connection('mysql')->dropIfExists('posts');
                    Schema::connection('mysql')->rename('posts_new', 'posts');
                }
            };
            PHP);

        // The drop kept the default copy (known limitation), so the rename may have replaced either copy.
        foreach ([null, false, 'mysql'] as $reader) {
            $this->assertSame(['id', 'title', 'body'], self::columns($schema->findTable($reader, 'posts')));
        }
    }

    #[Test]
    public function foreign_id_for_reads_the_referenced_models_connection(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            use Tests\Psalm\LaravelPlugin\Unit\Fixtures\Models\ScalarFieldsModel;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('reporting')->create('scalar_fields_models', function (Blueprint $table): void {
                        $table->uuid('id');
                    });
                    Schema::connection('sales')->create('scalar_fields_models', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('sales')->create('purchases', function (Blueprint $table): void {
                        $table->foreignIdFor(ScalarFieldsModel::class);
                    });
                }
            };
            PHP);

        // The writer's (`sales`) and the default reader's view both have an int `id`: only the model's own
        // connection (`reporting`) gives string.
        $purchases = $schema->findTable('sales', 'purchases');
        $this->assertNotNull($purchases);
        $this->assertTableHasNotNullableColumnOfType('scalar_fields_model_id', 'string', $purchases);
    }

    #[Test]
    public function foreign_id_for_survives_a_connection_name_that_throws(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            use Tests\Psalm\LaravelPlugin\Unit\Fixtures\Models\ThrowingConnectionModel;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('throwing_connection_models', function (Blueprint $table): void {
                        $table->uuid('id');
                    });
                    Schema::create('purchases', function (Blueprint $table): void {
                        $table->foreignIdFor(ThrowingConnectionModel::class);
                    });
                }
            };
            PHP);

        $this->assertSchemaHasTableAndNotNullableColumnOfType('purchases.throwing_connection_model_id', 'string', $schema);
    }

    /** @return list<string>|null */
    private static function columns(?SchemaTable $table): ?array
    {
        return $table instanceof SchemaTable ? \array_keys($table->columns) : null;
    }
}
