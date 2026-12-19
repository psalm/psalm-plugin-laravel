<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaTable;

/**
 * Tables are kept per connection: an operation on one connection never removes or alters
 * a table created on another known one. larastan/larastan#2550.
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
                        $table->dropColumn('id');
                    });
                }
            };
            PHP);

        $this->assertSame(['id'], self::columns($schema->findTable('a', 'dropped')));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'renamed')));
        $this->assertNull($schema->findTable('a', 'renamed_on_b'));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'blueprint_renamed')));
        $this->assertSame(['id'], self::columns($schema->findTable('a', 'altered')));
        // b never had `altered`: the auto-created copy holds only what b's call added, as for any unseen table.
        $this->assertSame(['only_on_b'], self::columns($schema->findTable('b', 'altered')));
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
        $this->assertArrayNotHasKey('user_logs', $schema->tables);
    }

    #[Test]
    public function unknown_connections_act_like_todays_single_map(): void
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
                    });
                    Schema::connection($this->connectionName)->table('user_logs', function (Blueprint $table): void {
                        $table->string('added_by_unknown');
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
        $this->assertSame(['uuid'], self::columns($schema->findTable('logs', 'recreated')));
        $this->assertNull($schema->findTable('logs', 'dropped'));
    }

    #[Test]
    public function custom_bases_constructors_and_overridden_get_connection_are_unknown(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends \App\Database\TenantMigration {
                protected $connection = 'tenant';

                public function up(): void
                {
                    Schema::create('custom_base', function (Blueprint $table): void {
                        $table->id();
                    });
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                protected $connection = 'tenant';

                public function up(): void
                {
                    Schema::create('overridden', function (Blueprint $table): void {
                        $table->id();
                    });
                }

                public function getConnection(): ?string
                {
                    return config('tenant.connection');
                }
            };
            PHP);
        $this->addMigrationStatements($schema, self::HEADER . <<<'PHP'
            return new class extends Migration {
                protected $connection = 'tenant';

                public function __construct()
                {
                    $this->connection = config('tenant.connection');
                }

                public function up(): void
                {
                    Schema::create('constructed', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection($this->connection)->create('constructed_by_property', function (Blueprint $table): void {
                        $table->id();
                    });
                }
            };
            PHP);

        $this->assertArrayHasKey('custom_base', $schema->tables);
        $this->assertArrayHasKey('overridden', $schema->tables);
        $this->assertArrayHasKey('constructed', $schema->tables);
        $this->assertArrayHasKey('constructed_by_property', $schema->tables);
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
    public function a_named_reader_never_reads_another_named_connections_table(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('a')->create('events', function (Blueprint $table): void {
                        $table->id();
                    });
                    Schema::connection('b')->create('events', function (Blueprint $table): void {
                        $table->uuid('uuid');
                    });
                }
            };
            PHP);

        $this->assertSame(['id'], self::columns($schema->findTable('a', 'events')));
        $this->assertSame(['uuid'], self::columns($schema->findTable('b', 'events')));
        $this->assertNull($schema->findTable('c', 'events'));
        // Either copy may be the default connection's: read the first rather than withhold the table.
        $this->assertSame(['id'], self::columns($schema->findTable(null, 'events')));
    }

    #[Test]
    public function a_default_connection_call_reaches_every_named_copy(): void
    {
        $schema = $this->schemaFromMigration(self::HEADER . <<<'PHP'
            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('a')->create('events', function (Blueprint $table): void {
                        $table->id();
                        $table->string('legacy');
                    });
                    Schema::connection('b')->create('events', function (Blueprint $table): void {
                        $table->uuid('uuid');
                        $table->string('legacy');
                    });

                    Schema::table('events', function (Blueprint $table): void {
                        $table->string('name');
                    });
                    Schema::dropColumns('events', ['legacy']);
                    Schema::rename('events', 'logged_events');
                }
            };
            PHP);

        $this->assertSame(['id', 'name'], self::columns($schema->findTable('a', 'logged_events')));
        $this->assertSame(['uuid', 'name'], self::columns($schema->findTable('b', 'logged_events')));
        $this->assertNull($schema->findTable('a', 'events'));
        $this->assertArrayNotHasKey('logged_events', $schema->tables);
    }

    /** @return list<string>|null */
    private static function columns(?SchemaTable $table): ?array
    {
        return $table instanceof SchemaTable ? \array_keys($table->columns) : null;
    }
}
