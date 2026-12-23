<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;

#[CoversClass(SchemaAggregator::class)]
final class RawSqlStatementTest extends AbstractSchemaAggregatorTestCase
{
    #[Test]
    public function db_statement_create_table_is_parsed(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\DB;

            return new class extends Migration {
                public function up(): void
                {
                    DB::statement('CREATE TABLE `audit_logs` (`id` bigint unsigned NOT NULL, `note` varchar(255) NULL)');
                }
            };
            PHP);

        $table = $schema->tables['audit_logs'];
        $this->assertTableHasNotNullableColumnOfType('id', 'int', $table);
        $this->assertTableHasNullableColumnOfType('note', 'string', $table);
    }

    #[Test]
    public function every_statement_of_a_db_unprepared_heredoc_is_applied(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\DB;

            return new class extends Migration {
                public function up(): void
                {
                    DB::unprepared(<<<'SQL'
                        CREATE TABLE "events" (
                            "id" bigint NOT NULL,
                            "name" varchar(255) NOT NULL
                        );
                        INSERT INTO "events" ("id", "name") VALUES (1, 'a;b');
                        CREATE TABLE "jobs_archive" ("id" bigint NOT NULL);
                        SQL);
                }
            };
            PHP);

        $this->assertTableHasNotNullableColumnOfType('name', 'string', $schema->tables['events']);
        $this->assertTableHasColumn('id', $schema->tables['jobs_archive']);
    }

    #[Test]
    public function table_created_by_sql_can_be_altered_by_later_blueprint_calls(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\DB;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    DB::statement('CREATE TABLE `audit_logs` (`id` bigint NOT NULL, `legacy` text NULL)');

                    Schema::table('audit_logs', function (Blueprint $table) {
                        $table->string('actor');
                        $table->dropColumn('legacy');
                    });
                }
            };
            PHP);

        $table = $schema->tables['audit_logs'];
        $this->assertTableHasColumn('id', $table);
        $this->assertTableHasNotNullableColumnOfType('actor', 'string', $table);
        $this->assertArrayNotHasKey('legacy', $table->columns);
    }

    #[Test]
    public function dynamic_sql_is_skipped(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\DB;

            return new class extends Migration {
                public function up(): void
                {
                    $name = 'dynamic_one';
                    DB::statement("CREATE TABLE {$name} (id int NOT NULL)");
                    DB::statement('CREATE TABLE ' . $name . ' (id int NOT NULL)');
                    DB::statement(sprintf('CREATE TABLE %s (id int NOT NULL)', $name));
                }
            };
            PHP);

        $this->assertSame([], $schema->tables);
    }

    #[Test]
    public function sql_in_down_is_ignored(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\DB;

            return new class extends Migration {
                public function up(): void
                {
                }

                public function down(): void
                {
                    DB::statement('CREATE TABLE `restored` (`id` int NOT NULL)');
                }
            };
            PHP);

        $this->assertSame([], $schema->tables);
    }

    #[Test]
    public function unrelated_db_class_is_ignored(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            namespace Database\Migrations;

            use App\Support\DB;
            use Illuminate\Database\Migrations\Migration;

            return new class extends Migration {
                public function up(): void
                {
                    DB::statement('CREATE TABLE `userland` (`id` int NOT NULL)');
                }
            };
            PHP);

        $this->assertSame([], $schema->tables);
    }

    #[Test]
    public function other_db_methods_are_ignored(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\DB;

            return new class extends Migration {
                public function up(): void
                {
                    DB::select('CREATE TABLE `selected` (`id` int NOT NULL)');
                }
            };
            PHP);

        $this->assertSame([], $schema->tables);
    }

    #[Test]
    public function create_table_like_does_not_register_a_bogus_column(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\DB;

            return new class extends Migration {
                public function up(): void
                {
                    DB::statement('CREATE TABLE `copy` (LIKE `original`)');
                }
            };
            PHP);

        $this->assertSame([], $schema->tables);
    }

    #[Test]
    public function if_not_exists_keeps_an_already_known_table(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\DB;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('a', function (Blueprint $table) {
                        $table->string('kept');
                    });

                    DB::statement('CREATE TABLE IF NOT EXISTS `a` (`replaced` int NOT NULL)');
                    DB::statement('CREATE TABLE IF NOT EXISTS `b` (`fresh` int NOT NULL)');
                }
            };
            PHP);

        $this->assertTableHasColumn('kept', $schema->tables['a']);
        $this->assertArrayNotHasKey('replaced', $schema->tables['a']->columns);
        $this->assertTableHasColumn('fresh', $schema->tables['b']);
    }

    #[Test]
    public function alter_table_sql_changes_a_table_created_by_blueprint(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\DB;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('memories', function (Blueprint $table) {
                        $table->string('note');
                        $table->string('legacy');
                        $table->enum('status', ['on', 'off']);
                    });

                    DB::statement('ALTER TABLE memories ADD COLUMN embedding vector(1536)');
                    DB::statement('ALTER TABLE memories ALTER COLUMN note DROP NOT NULL');
                    DB::statement('ALTER TABLE memories DROP COLUMN legacy');
                    DB::statement("ALTER TABLE memories MODIFY status ENUM('on', 'off', 'draft') NOT NULL");
                    DB::statement('ALTER TABLE unknown ADD COLUMN age int');
                }
            };
            PHP);

        $this->assertSame(['memories'], \array_keys($schema->tables));
        $table = $schema->tables['memories'];
        $this->assertSame(['note', 'status', 'embedding'], \array_keys($table->columns));
        $this->assertTableHasNullableColumnOfType('note', 'string', $table);
        $this->assertSame(['on', 'off', 'draft'], $table->columns['status']->options);
    }
}
