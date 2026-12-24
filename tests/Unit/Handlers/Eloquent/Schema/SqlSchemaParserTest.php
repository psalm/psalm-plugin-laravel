<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumn;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumnDefault;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SqlSchemaParser;

#[CoversClass(SqlSchemaParser::class)]
final class SqlSchemaParserTest extends TestCase
{
    private SqlSchemaParser $parser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new SqlSchemaParser();
    }

    private function parse(string $sql): SchemaAggregator
    {
        $aggregator = new SchemaAggregator();
        $this->parser->addToAggregator($sql, $aggregator);

        return $aggregator;
    }

    // ──────────────────────────────────────────────────
    // MySQL: basic CREATE TABLE parsing
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_mysql_create_table(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `users` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `users_email_unique` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL;

        $schema = $this->parse($sql);

        $this->assertArrayHasKey('users', $schema->tables);

        $table = $schema->tables['users'];
        $this->assertCount(3, $table->columns);

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['id']->type);
        $this->assertTrue($table->columns['id']->unsigned);
        $this->assertFalse($table->columns['id']->nullable);

        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['name']->type);
        $this->assertFalse($table->columns['name']->nullable);

        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['email']->type);
    }

    // ──────────────────────────────────────────────────
    // MySQL: integer types
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_mysql_integer_types(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `col_int` int NOT NULL,
              `col_bigint` bigint unsigned NOT NULL,
              `col_mediumint` mediumint unsigned NOT NULL,
              `col_smallint` smallint NOT NULL,
              `col_tinyint` tinyint unsigned NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['col_int']->type);
        $this->assertFalse($table->columns['col_int']->unsigned);

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['col_bigint']->type);
        $this->assertTrue($table->columns['col_bigint']->unsigned);

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['col_mediumint']->type);
        $this->assertTrue($table->columns['col_mediumint']->unsigned);

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['col_smallint']->type);

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['col_tinyint']->type);
        $this->assertTrue($table->columns['col_tinyint']->unsigned);
    }

    #[Test]
    public function it_parses_mysql_year_type(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `founded_in` year NOT NULL,
              `closed_in` year(4) DEFAULT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        $this->assertSame(SchemaColumn::TYPE_YEAR, $table->columns['founded_in']->type);
        $this->assertFalse($table->columns['founded_in']->nullable);

        $this->assertSame(SchemaColumn::TYPE_YEAR, $table->columns['closed_in']->type);
        $this->assertTrue($table->columns['closed_in']->nullable);
    }

    // ──────────────────────────────────────────────────
    // MySQL: tinyint(1) → boolean
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_maps_tinyint_1_to_boolean(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `is_active` tinyint(1) NOT NULL,
              `is_visible` tinyint(1) NOT NULL DEFAULT '0'
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_BOOL, $table->columns['is_active']->type);
        $this->assertSame(SchemaColumn::TYPE_BOOL, $table->columns['is_visible']->type);
    }

    #[Test]
    public function it_does_not_map_tinyint_without_1_to_boolean(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `priority` tinyint unsigned NOT NULL,
              `level` tinyint(4) NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['priority']->type);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['level']->type);
    }

    // ──────────────────────────────────────────────────
    // MySQL: string types
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_mysql_string_types(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `col_varchar` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              `col_char` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              `col_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              `col_mediumtext` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              `col_longtext` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
              `col_json` json NOT NULL,
              `col_date` date NOT NULL,
              `col_datetime` datetime NOT NULL,
              `col_timestamp` timestamp NULL DEFAULT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        foreach ($table->columns as $column) {
            $this->assertSame(SchemaColumn::TYPE_STRING, $column->type, "Column {$column->name} should be string");
        }
    }

    // ──────────────────────────────────────────────────
    // MySQL: float types
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_mysql_float_types(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `col_decimal` decimal(5,2) NOT NULL,
              `col_float` float NOT NULL,
              `col_double` double NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['col_decimal']->type);
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['col_float']->type);
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['col_double']->type);
    }

    // ──────────────────────────────────────────────────
    // MySQL: nullability
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_nullability(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `required` varchar(255) NOT NULL,
              `optional_null` varchar(255) DEFAULT NULL,
              `optional_explicit` varchar(255) NULL DEFAULT NULL,
              `optional_implicit` varchar(255)
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        $this->assertFalse($table->columns['required']->nullable);
        $this->assertTrue($table->columns['optional_null']->nullable);
        $this->assertTrue($table->columns['optional_explicit']->nullable);
        $this->assertTrue($table->columns['optional_implicit']->nullable);
    }

    // ──────────────────────────────────────────────────
    // MySQL: default values
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_default_string(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `status` varchar(20) NOT NULL DEFAULT 'draft'
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['status'];
        $this->assertInstanceOf(SchemaColumnDefault::class, $column->default);
        $this->assertTrue($column->default->resolvable);
        $this->assertSame('draft', $column->default->value);
    }

    #[Test]
    public function it_parses_no_default_as_null(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `name` varchar(255) NOT NULL
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['name'];
        $this->assertNotInstanceOf(SchemaColumnDefault::class, $column->default);
    }

    #[Test]
    public function it_marks_function_default_as_unresolvable(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['created_at'];
        $this->assertInstanceOf(SchemaColumnDefault::class, $column->default);
        $this->assertFalse($column->default->resolvable);
    }

    // ──────────────────────────────────────────────────
    // MySQL: enum
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_mysql_enum(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `status` enum('draft','published','archived') NOT NULL DEFAULT 'draft'
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['status'];
        $this->assertSame(SchemaColumn::TYPE_ENUM, $column->type);
        $this->assertSame(['draft', 'published', 'archived'], $column->options);
        $this->assertInstanceOf(SchemaColumnDefault::class, $column->default);
        $this->assertSame('draft', $column->default->value);
    }

    // ──────────────────────────────────────────────────
    // PostgreSQL: basic parsing
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_postgresql_create_table(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public.users (
                id bigint NOT NULL,
                name character varying(255) NOT NULL,
                email character varying(255) NOT NULL,
                is_active boolean DEFAULT true NOT NULL,
                created_at timestamp(0) without time zone,
                updated_at timestamp(0) without time zone
            );
            SQL;

        $schema = $this->parse($sql);
        $table = $schema->tables['users'];

        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['id']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['name']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['email']->type);
        $this->assertSame(SchemaColumn::TYPE_BOOL, $table->columns['is_active']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['created_at']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['updated_at']->type);
    }

    #[Test]
    public function it_parses_postgresql_serial_types(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public.test (
                id serial NOT NULL,
                big_id bigserial NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['id']->type);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['big_id']->type);
    }

    #[Test]
    public function it_parses_postgresql_boolean_default(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public.test (
                active boolean DEFAULT false NOT NULL,
                visible boolean DEFAULT true NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_BOOL, $table->columns['active']->type);
        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['active']->default);
        $this->assertFalse($table->columns['active']->default->value);

        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['visible']->default);
        $this->assertTrue($table->columns['visible']->default->value);
    }

    #[Test]
    public function it_parses_postgresql_double_quoted_identifiers(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public."user-profiles" (
                "user-id" integer NOT NULL,
                "full-name" character varying(255)
            );
            SQL;

        $schema = $this->parse($sql);
        $table = $schema->tables['user-profiles'];
        $this->assertArrayHasKey('user-id', $table->columns);
        $this->assertArrayHasKey('full-name', $table->columns);
    }

    #[Test]
    public function it_parses_postgresql_jsonb(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public.test (
                data jsonb NOT NULL,
                meta json DEFAULT '{}'::json
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['data']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['meta']->type);
    }

    #[Test]
    public function it_parses_postgresql_numeric_type(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public.test (
                amount numeric(10,2) NOT NULL,
                ratio double precision NOT NULL,
                score real NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['amount']->type);
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['ratio']->type);
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['score']->type);
    }

    // ──────────────────────────────────────────────────
    // SQLite: sqlite3 .schema output
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_parses_sqlite_schema_output(): void
    {
        // SQLite's `.schema --indent` produces unquoted identifiers and
        // uses INTEGER PRIMARY KEY for autoincrement, varchar without length, etc.
        $sql = <<<'SQL'
            CREATE TABLE users(
              id integer NOT NULL PRIMARY KEY AUTOINCREMENT,
              name varchar NOT NULL,
              email varchar NOT NULL,
              is_admin integer NOT NULL DEFAULT 0,
              bio text,
              created_at datetime,
              updated_at datetime
            );
            SQL;

        $table = $this->parse($sql)->tables['users'];

        $this->assertCount(7, $table->columns);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['id']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['name']->type);
        $this->assertFalse($table->columns['name']->nullable);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['email']->type);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['is_admin']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['bio']->type);
        $this->assertTrue($table->columns['bio']->nullable);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['created_at']->type);
    }

    #[Test]
    public function it_handles_sql_with_no_create_table(): void
    {
        $sql = <<<'SQL'
            /*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
            DROP TABLE IF EXISTS `users`;
            INSERT INTO `migrations` VALUES (1,'create_users_table',1);
            SQL;

        $schema = $this->parse($sql);
        $this->assertCount(0, $schema->tables);
    }

    #[Test]
    public function it_skips_constraint_lines(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `posts` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `user_id` bigint unsigned NOT NULL,
              `title` varchar(255) NOT NULL,
              PRIMARY KEY (`id`),
              KEY `posts_user_id_foreign` (`user_id`),
              CONSTRAINT `posts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
            ) ENGINE=InnoDB;
            SQL;

        $table = $this->parse($sql)->tables['posts'];

        // Only actual columns, not constraints/indexes
        $this->assertCount(3, $table->columns);
        $this->assertArrayHasKey('id', $table->columns);
        $this->assertArrayHasKey('user_id', $table->columns);
        $this->assertArrayHasKey('title', $table->columns);
    }

    #[Test]
    public function it_skips_specialized_indexes_but_keeps_columns_named_like_them(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `places` (
              `body` text NOT NULL,
              `location` point NOT NULL,
              vector vector(3) NOT NULL,
              FULLTEXT KEY `ft` (`body`),
              SPATIAL KEY `sp` (`location`),
              VECTOR KEY `emb` (`vector`)
            );
            SQL;

        $this->assertSame(['body', 'location', 'vector'], \array_keys($this->parse($sql)->tables['places']->columns));
    }

    #[Test]
    public function it_reads_unquoted_key_index_and_exclude_columns_from_pg_dump(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE public.users (
                id bigint NOT NULL,
                key character varying(255) NOT NULL,
                index integer,
                exclude boolean DEFAULT false NOT NULL,
                "check" text,
                amount numeric(8,2)
            );
            SQL;

        $columns = $this->parse($sql)->tables['users']->columns;

        $this->assertSame(['id', 'key', 'index', 'exclude', 'check', 'amount'], \array_keys($columns));
        $this->assertSame(SchemaColumn::TYPE_STRING, $columns['key']->type);
        $this->assertFalse($columns['key']->nullable);
        $this->assertSame(SchemaColumn::TYPE_INT, $columns['index']->type);
        $this->assertTrue($columns['index']->nullable);
        $this->assertSame(SchemaColumn::TYPE_BOOL, $columns['exclude']->type);
        $this->assertFalse($columns['exclude']->nullable);
    }

    #[Test]
    public function it_distinguishes_inline_index_lines_from_columns_named_like_index_keywords(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `t` (
              a int,
              b int,
              c int,
              d int,
              e varchar(10),
              f int,
              key varchar(255),
              index numeric(8,2) NOT NULL,
              KEY idx_a (a),
              INDEX idx_b(b),
              KEY (c),
              INDEX idx_d USING BTREE (d),
              KEY `idx_e` ((lower(e))),
              EXCLUDE USING gist (f WITH =),
              KEY "idx_g" ("g"),
              KEY `a``b` (`c`),
              KEY idx$h (h),
              EXCLUDE USING "gist" (f WITH =)
            );
            SQL;

        $this->assertSame(
            ['a', 'b', 'c', 'd', 'e', 'f', 'key', 'index'],
            \array_keys($this->parse($sql)->tables['t']->columns),
        );
    }

    // ──────────────────────────────────────────────────
    // Edge cases from real-world dumps
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_handles_mysql_set_type(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `permissions` set('read','write','execute') NOT NULL
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['permissions'];
        $this->assertSame(SchemaColumn::TYPE_SET, $column->type);
        $this->assertSame(['read', 'write', 'execute'], $column->options);
    }

    #[Test]
    public function it_unescapes_sql_doubled_quotes_in_enum_options(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `status` enum('it''s','won''t','O''Reilly') NOT NULL
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['status'];
        $this->assertSame(SchemaColumn::TYPE_ENUM, $column->type);
        $this->assertSame(["it's", "won't", "O'Reilly"], $column->options);
    }

    /** @see https://github.com/psalm/psalm-plugin-laravel/issues/2595 */
    #[Test]
    public function it_reads_mysql_double_quoted_strings(): void
    {
        $columns = $this->parse(<<<'SQL'
            CREATE TABLE jobs (
              status ENUM('queued', "done", "say ""hi""", "it's") NOT NULL DEFAULT "done",
              flags SET("a", "b") NOT NULL
            );
            SQL)->tables['jobs']->columns;

        $this->assertSame(SchemaColumn::TYPE_ENUM, $columns['status']->type);
        $this->assertSame(['queued', 'done', 'say "hi"', "it's"], $columns['status']->options);
        $this->assertSame('done', $columns['status']->default?->value);
        $this->assertSame(['a', 'b'], $columns['flags']->options);
    }

    #[Test]
    public function it_drops_all_enum_options_when_one_is_unreadable(): void
    {
        $tables = $this->parse(<<<'SQL'
            CREATE TABLE jobs (escaped ENUM("a\nb", 'c') NOT NULL, charset ENUM('a', _utf8mb4'b') NOT NULL);
            SET sql_mode = 'ANSI_QUOTES';
            CREATE TABLE ansi (status ENUM('queued', "done") NOT NULL);
            SQL)->tables;

        foreach ([$tables['jobs']->columns['escaped'], $tables['jobs']->columns['charset'], $tables['ansi']->columns['status']] as $column) {
            $this->assertSame([SchemaColumn::TYPE_ENUM, []], [$column->type, $column->options]);
        }
    }

    #[Test]
    public function it_unescapes_sql_string_defaults(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `name` varchar(255) NOT NULL DEFAULT 'it''s a test'
            );
            SQL;

        $column = $this->parse($sql)->tables['test']->columns['name'];
        $this->assertInstanceOf(SchemaColumnDefault::class, $column->default);
        $this->assertSame("it's a test", $column->default->value);
    }

    #[Test]
    public function it_handles_backslash_escapes_in_comments(): void
    {
        // mysqldump may use backslash escapes in COMMENT strings
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `name` varchar(255) NOT NULL COMMENT 'it\'s a column',
              `value` int NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertCount(2, $table->columns);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['name']->type);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['value']->type);
    }

    #[Test]
    public function it_parses_create_table_if_not_exists(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE IF NOT EXISTS `users` (
              `id` bigint unsigned NOT NULL,
              `name` varchar(255) NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['users'];
        $this->assertCount(2, $table->columns);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['id']->type);
    }

    #[Test]
    public function it_falls_back_to_mixed_for_unknown_types(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `data` xml NOT NULL,
              `amount` money NOT NULL,
              `flags` bit(8) NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_MIXED, $table->columns['data']->type);
        $this->assertSame(SchemaColumn::TYPE_MIXED, $table->columns['amount']->type);
        $this->assertSame(SchemaColumn::TYPE_MIXED, $table->columns['flags']->type);
    }

    #[Test]
    public function it_parses_mysql_quoted_numeric_defaults_as_strings(): void
    {
        // mysqldump quotes numeric defaults like DEFAULT '0' and DEFAULT '0.00'
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `count` int NOT NULL DEFAULT '0',
              `price` decimal(10,2) NOT NULL DEFAULT '0.00'
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        // Quoted defaults are parsed as strings, matching mysqldump output format
        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['count']->default);
        $this->assertSame('0', $table->columns['count']->default->value);

        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['price']->default);
        $this->assertSame('0.00', $table->columns['price']->default->value);
    }

    #[Test]
    public function it_handles_postgresql_typecast_defaults_as_unresolvable(): void
    {
        // pg_dump produces type-cast syntax like '{}'::json or 'now'::timestamp
        $sql = <<<'SQL'
            CREATE TABLE public.test (
                meta json DEFAULT '{}'::json,
                started_at timestamp DEFAULT 'now'::timestamp
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        // Type-cast defaults are not statically resolvable
        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['meta']->default);
        $this->assertFalse($table->columns['meta']->default->resolvable);

        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['started_at']->default);
        $this->assertFalse($table->columns['started_at']->default->resolvable);
    }

    #[Test]
    public function it_handles_on_update_current_timestamp(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `occurred_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              `recorded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['occurred_at']->type);
        $this->assertFalse($table->columns['occurred_at']->nullable);
        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['occurred_at']->default);
        $this->assertFalse($table->columns['occurred_at']->default->resolvable);

        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['recorded_at']->default);
        $this->assertFalse($table->columns['recorded_at']->default->resolvable);
    }

    #[Test]
    public function it_handles_generated_columns(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `price` decimal(10,2) NOT NULL,
              `tax` decimal(10,2) GENERATED ALWAYS AS (`price` * 0.2) STORED
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        // GENERATED is recognized as a modifier keyword, so the type is parsed correctly
        $this->assertSame(SchemaColumn::TYPE_FLOAT, $table->columns['tax']->type);
    }

    #[Test]
    public function it_parses_negative_numeric_defaults(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `offset` int NOT NULL DEFAULT -1,
              `adjustment` decimal(5,2) NOT NULL DEFAULT -3.14
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];

        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['offset']->default);
        $this->assertSame(-1, $table->columns['offset']->default->value);

        $this->assertInstanceOf(SchemaColumnDefault::class, $table->columns['adjustment']->default);
        $this->assertSame(-3.14, $table->columns['adjustment']->default->value);
    }

    #[Test]
    public function it_parses_binary_and_blob_types(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `test` (
              `hash` binary(32) NOT NULL,
              `data` blob NOT NULL,
              `big_data` longblob NOT NULL,
              `file` varbinary(1024) NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['test'];
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['hash']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['data']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['big_data']->type);
        $this->assertSame(SchemaColumn::TYPE_STRING, $table->columns['file']->type);
    }

    #[Test]
    public function it_overwrites_table_on_duplicate_create_table(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `users` (
              `id` bigint unsigned NOT NULL,
              `name` varchar(255) NOT NULL,
              `old_col` varchar(255) NOT NULL
            );
            CREATE TABLE `users` (
              `id` bigint unsigned NOT NULL,
              `email` varchar(255) NOT NULL
            );
            SQL;

        $table = $this->parse($sql)->tables['users'];

        // Second CREATE TABLE wins — overwrites the first
        $this->assertCount(2, $table->columns);
        $this->assertArrayHasKey('id', $table->columns);
        $this->assertArrayHasKey('email', $table->columns);
        $this->assertArrayNotHasKey('name', $table->columns);
    }

    #[Test]
    public function it_ignores_commented_tables_and_commas_in_comments(): void
    {
        $schema = $this->parse(<<<'SQL'
            CREATE TABLE users (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              `email` VARCHAR(255) NOT NULL
            );
            -- CREATE TABLE users (
            --   `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            --   `legacy_name` VARCHAR(255) NOT NULL
            -- );
            CREATE TABLE maps (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              map_name VARCHAR(64) NOT NULL,   -- e.g. body_regex, url_regex
              pattern TEXT /* ignored, ignored */ NOT NULL,
              ## old fields below
              score INT DEFAULT NULL
            );
            #CREATE TABLE maps_generic (
            #  id INT
            #);
            /* CREATE TABLE also_ignored (id INT); */
            SQL);

        $this->assertSame(['users', 'maps'], \array_keys($schema->tables));
        $this->assertSame(['id', 'email'], \array_keys($schema->tables['users']->columns));
        $this->assertSame(['id', 'map_name', 'pattern', 'score'], \array_keys($schema->tables['maps']->columns));
    }

    #[Test]
    public function it_handles_pg_dump_operators_and_quoted_spans(): void
    {
        $schema = $this->parse(<<<'SQL'
            -- PostgreSQL database dump
            \restrict key

            CREATE TABLE "app.schema"."users" (
                data jsonb,
                generated text GENERATED ALWAYS AS (data #>> '{name}') STORED,
                "after"",)" integer,
                note text DEFAULT $tag$; -- # /* , ) PRIMARY KEY NOT NULL$tag$,
                CHECK ((data #>> '{name}') ^@$str$a; -- text$str$)
            );
            CREATE INDEX users_name ON "app.schema"."users" ((data #>> '{name}'));
            COMMENT ON TABLE "app.schema"."users" IS 'CREATE TABLE ignored (id int);';
            CREATE TABLE public.last (id integer)
            SQL);

        $this->assertSame(['users', 'last'], \array_keys($schema->tables));
        $columns = $schema->tables['users']->columns;
        $this->assertSame(['data', 'generated', 'after",)', 'note'], \array_keys($columns));
        $this->assertTrue($columns['note']->nullable);
    }

    #[Test]
    public function it_preserves_mysql_executable_comments_but_skips_routine_bodies(): void
    {
        $schema = $this->parse(<<<'SQL'
            CREATE TABLE x (`y` INT);
            DELIMITER ;;
            /*!50003 CREATE*/ /*!50020 DEFINER=`root`@`localhost`*/ /*!50003 PROCEDURE p()
            BEGIN;
              ALTER TABLE x DROP COLUMN y;
              CREATE TABLE ignored (id int);
            END */;;
            DELIMITER $$
            CREATE PROCEDURE q() BEGIN; ALTER TABLE x DROP COLUMN y; END$$
            DELIMITER ;
            /*!50001 CREATE TABLE v (id int) */;
            /*M!100100 CREATE TABLE `s`.`w` (`a``,)` int) */;
            SQL);

        $this->assertSame(['x', 'v', 'w'], \array_keys($schema->tables));
        $this->assertSame(['y'], \array_keys($schema->tables['x']->columns));
        $this->assertSame(['id'], \array_keys($schema->tables['v']->columns));
        $this->assertSame(['a`,)'], \array_keys($schema->tables['w']->columns));
    }

    #[Test]
    public function it_infers_primary_key_nullability_without_reading_literal_keywords(): void
    {
        $tables = $this->parse(<<<'SQL'
            CREATE TABLE users (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `email` VARCHAR(255) NOT NULL
            );
            CREATE TABLE posts (
              `id` BIGINT UNSIGNED AUTO_INCREMENT,
              `title` VARCHAR(255) NOT NULL,
              `locale` VARCHAR(10),
              `note` TEXT DEFAULT 'it''s -- not null # /* ;' COMMENT 'not null or primary key',
              CONSTRAINT `post_pk` PRIMARY KEY USING BTREE (`id` DESC, `locale`(5) ASC)
            );
            SQL)->tables;

        $this->assertSame(SchemaColumn::TYPE_INT, $tables['users']->columns['id']->type);
        $this->assertFalse($tables['users']->columns['id']->nullable);
        $this->assertSame(SchemaColumn::TYPE_INT, $tables['posts']->columns['id']->type);
        $this->assertFalse($tables['posts']->columns['id']->nullable);
        $this->assertFalse($tables['posts']->columns['locale']->nullable);
        $this->assertTrue($tables['posts']->columns['note']->nullable);
        $this->assertSame("it's -- not null # /* ;", $tables['posts']->columns['note']->default->value ?? null);
    }

    #[Test]
    public function it_applies_the_issues_add_and_drop_column_statements(): void
    {
        $columns = $this->parse(<<<'SQL'
            CREATE TABLE users (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              `email` VARCHAR(255) NOT NULL
            );
            ALTER TABLE users ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 0;
            ALTER TABLE users DROP COLUMN `email`;
            SQL)->tables['users']->columns;

        $this->assertSame(['id', 'session_version'], \array_keys($columns));
        $this->assertFalse($columns['session_version']->nullable);
        $this->assertSame(0, $columns['session_version']->default->value ?? null);
    }

    #[Test]
    public function it_applies_mysql_actions_only_to_proven_tables_and_columns(): void
    {
        $tables = $this->parse(<<<'SQL'
            ALTER TABLE unknown ADD COLUMN id INT;
            CREATE TABLE `main`.`members` (
                id INT, email VARCHAR(20), `key` INT, `index` INT, `partition` INT
            );
            ALTER TABLE `main`.`members`
                ADD COLUMN(score DECIMAL(8,2), `label` TEXT, old INT),
                ADD COLUMN IF NOT EXISTS email INT,
                ADD INDEX idx_score (score),
                ADD FULLTEXT KEY idx_label (label),
                ADD CONSTRAINT contact UNIQUE (email),
                DROP KEY idx_score,
                DROP PARTITION p1,
                DROP CONSTRAINT contact,
                DROP COLUMN IF EXISTS old RESTRICT,
                CHANGE COLUMN missing phantom VARCHAR(20),
                MODIFY COLUMN missing INT,
                MODIFY score BIGINT UNSIGNED NOT NULL DEFAULT 7,
                CHANGE email address VARCHAR(40) NOT NULL,
                RENAME INDEX idx_label TO label,
                RENAME COLUMN label TO caption,
                ENGINE=InnoDB;
            ALTER TABLE members RENAME `archive`.`people`;
            ALTER TABLE people DROP COLUMN `index` CASCADE;
            SQL)->tables;

        $this->assertSame(['people'], \array_keys($tables));
        $columns = $tables['people']->columns;
        $this->assertSame(['id', 'key', 'partition', 'score', 'address', 'caption'], \array_keys($columns));
        $this->assertSame(SchemaColumn::TYPE_INT, $columns['score']->type);
        $this->assertTrue($columns['score']->unsigned);
        $this->assertFalse($columns['score']->nullable);
        $this->assertSame(7, $columns['score']->default->value ?? null);
        $this->assertSame(SchemaColumn::TYPE_STRING, $columns['address']->type);
    }

    #[Test]
    public function it_tracks_primary_keys_across_files_and_schema_changes(): void
    {
        $schema = $this->parse(<<<'SQL'
            CREATE TABLE public.members (id INT, code TEXT, title TEXT NOT NULL);
            ALTER TABLE ONLY public.members ADD CONSTRAINT member_pk PRIMARY KEY (id, code);
            SQL);

        $this->parser->addToAggregator(<<<'SQL'
            ALTER TABLE IF EXISTS ONLY "public"."members" *
                ALTER COLUMN id DROP NOT NULL,
                ALTER code SET DEFAULT 'active, new',
                ALTER code SET DATA TYPE varchar(40) COLLATE "C" USING code::text,
                ALTER code DROP NOT NULL,
                ALTER title DROP NOT NULL,
                ALTER unknown SET NOT NULL;
            ALTER TABLE members RENAME code TO slug;
            ALTER TABLE members RENAME TO people;
            ALTER TABLE people CHANGE COLUMN id member_id BIGINT;
            ALTER TABLE people MODIFY COLUMN member_id INT;
            ALTER TABLE people ALTER slug DROP NOT NULL;
            SQL, $schema);

        $table = $schema->tables['people'];
        $this->assertFalse($table->columns['member_id']->nullable);
        $this->assertFalse($table->columns['slug']->nullable);
        $this->assertSame('active, new', $table->columns['slug']->default->value ?? null);
        $this->assertTrue($table->columns['title']->nullable);

        $this->parser->addToAggregator(<<<'SQL'
            ALTER TABLE people DROP COLUMN member_id, ADD COLUMN member_id TEXT;
            ALTER TABLE people DROP PRIMARY KEY, ALTER title SET NOT NULL,
                ALTER slug DROP DEFAULT, ALTER slug TYPE integer USING length(slug);
            SQL, $schema);

        $this->assertTrue($table->columns['member_id']->nullable);
        $this->assertFalse($table->columns['title']->nullable);
        $this->assertFalse($table->columns['slug']->nullable);
        $this->assertNull($table->columns['slug']->default);
        $this->assertSame(SchemaColumn::TYPE_INT, $table->columns['slug']->type);

        $this->parser->addToAggregator('ALTER TABLE people ALTER slug DROP NOT NULL;', $schema);
        $this->assertTrue($table->columns['slug']->nullable);
    }

    #[Test]
    public function it_does_not_open_dollar_quotes_in_mysql_identifiers(): void
    {
        $schema = $this->parse(<<<'SQL'
            SET @$metric$ = 1;
            CREATE TABLE between_variables (id INT NOT NULL);
            SET @$metric$ = 2;
            CREATE TABLE $counter$ (id INT NOT NULL);
            CREATE TABLE after_dollar (id INT NOT NULL);
            SQL);

        $this->assertSame(['between_variables', '$counter$', 'after_dollar'], \array_keys($schema->tables));
    }

    #[Test]
    public function it_preserves_tables_after_double_minus_and_unmarked_pg_arrays(): void
    {
        $mysql = $this->parse(<<<'SQL'
            CREATE TABLE scores (a INT, b INT, n INT GENERATED ALWAYS AS (a--b) STORED);
            CREATE TABLE after_scores (id INT);
            SQL);
        $postgres = $this->parse(<<<'SQL'
            CREATE TABLE samples (labels TEXT[] DEFAULT ARRAY[']', 'x']);
            CREATE TABLE after_samples (id INT);
            SQL);

        $this->assertSame(
            [['scores', 'after_scores'], ['samples', 'after_samples']],
            [\array_keys($mysql->tables), \array_keys($postgres->tables)],
        );
    }

    #[Test]
    public function it_matches_pg_identifiers_after_folding_only_unquoted_names(): void
    {
        $columns = $this->parse(<<<'SQL'
            -- PostgreSQL database dump
            CREATE TABLE public."Mixed" ("Tag" TEXT, Drop_Me INT, Keep_Me INT);
            ALTER TABLE IF EXISTS public.mixed ADD COLUMN unintended TEXT;
            ALTER TABLE public."Mixed" DROP COLUMN IF EXISTS tag, DROP COLUMN DROP_ME;
            SQL)->tables['Mixed']->columns;

        $this->assertSame(['Tag', 'keep_me'], \array_keys($columns));
    }

    #[Test]
    public function it_only_uses_backslash_escapes_in_pg_escape_strings(): void
    {
        $schema = $this->parse(<<<'SQL'
            -- PostgreSQL database dump
            CREATE TABLE public.pg (
                path TEXT DEFAULT 'C:\',
                escaped TEXT DEFAULT E'it\'s a quote',
                arr TEXT[] DEFAULT ARRAY['one', 'two'],
                sample TEXT DEFAULT (ARRAY['C:\', 'D:\'])[1]
            );
            CREATE TABLE public.after_quote (id INT);
            SQL);

        $this->assertSame(['pg', 'after_quote'], \array_keys($schema->tables));
        $columns = $schema->tables['pg']->columns;
        $this->assertSame(['path', 'escaped', 'arr', 'sample'], \array_keys($columns));
        $this->assertSame('C:\\', $columns['path']->default->value ?? null);
        $this->assertSame("it's a quote", $columns['escaped']->default->value ?? null);
    }

    #[Test]
    public function it_keeps_tables_after_mysql_triggers_with_escaped_double_quotes(): void
    {
        $tables = $this->parse(<<<'SQL'
            CREATE TABLE a (note VARCHAR(40));
            DELIMITER ;;
            /*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER tr BEFORE INSERT ON a FOR EACH ROW SET NEW.note = "say \"hello" */;;
            DELIMITER ;
            CREATE TABLE z (id INT);
            SQL)->tables;

        $this->assertSame(['a', 'z'], \array_keys($tables));
    }

    #[Test]
    public function it_follows_mysql_sql_mode_in_both_lexing_and_column_parsing(): void
    {
        $tables = $this->parse(<<<'SQL'
            /*!50003 SET sql_mode = 'STRICT_TRANS_TABLES,NO_BACKSLASH_ESCAPES' */;
            CREATE TABLE paths (single_path TEXT DEFAULT 'C:\', double_path TEXT DEFAULT "D:\", tail INT);
            /*!50003 SET @@SESSION.sql_mode = @saved_sql_mode */;
            CREATE TABLE escaped (note TEXT DEFAULT 'it\'s', tail INT);
            SQL)->tables;

        $this->assertSame(
            ['C:\\', "it's", ['single_path', 'double_path', 'tail']],
            [
                $tables['paths']->columns['single_path']->default->value ?? null,
                $tables['escaped']->columns['note']->default->value ?? null,
                \array_keys($tables['paths']->columns ?? []),
            ],
        );
    }

    #[Test]
    public function it_respects_ansi_quotes_from_mysqldump_mode_lists(): void
    {
        $tables = $this->parse(<<<'SQL'
            /*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO,ANSI' */;
            SET @sql_mode = '';
            /*!50003 SET @saved_sql_mode = @@SESSION.sql_mode, sql_mode = 'STRICT_TRANS_TABLES' */;
            /*!50003 SET sql_mode = @SAVED_SQL_MODE */;
            CREATE TABLE "inventory" ("C:\" VARCHAR(255) DEFAULT NULL);
            /*!40101 SET sql_mode = @old_sql_mode */;
            CREATE TABLE "warehouse" ("id" INT NOT NULL, note TEXT DEFAULT "say \"hello");
            SQL)->tables;

        $this->assertSame(
            [['inventory', 'warehouse'], ['C:\\']],
            [\array_keys($tables), \array_keys($tables['inventory']->columns ?? [])],
        );
    }

    #[Test]
    public function it_ignores_non_session_sql_mode_assignments(): void
    {
        $tables = $this->parse(<<<'SQL'
            SET GLOBAL sql_mode = 'NO_BACKSLASH_ESCAPES';
            SET @@GLOBAL.sql_mode = 'NO_BACKSLASH_ESCAPES';
            SET PERSIST max_connections = 150, sql_mode = 'NO_BACKSLASH_ESCAPES';
            SET PERSIST_ONLY sql_mode = 'NO_BACKSLASH_ESCAPES';
            CREATE TABLE notes (body VARCHAR(128) DEFAULT 'it\'s fine');
            CREATE TABLE invoices (id INT);
            SQL)->tables;

        $this->assertSame(['notes', 'invoices'], \array_keys($tables));
    }

    #[Test]
    public function it_keeps_ddl_after_pg_copy_data(): void
    {
        $tables = $this->parse(<<<'SQL'
            -- PostgreSQL database dump
            CREATE TABLE public.notes (body text);
            COPY public.notes(body)FROM STDIN;
            O'Reilly
            \.
            CREATE TABLE public.later (id integer);
            SQL)->tables;

        $this->assertSame(['notes', 'later'], \array_keys($tables));
    }

    #[Test]
    public function it_keeps_ddl_after_compact_pg_comments(): void
    {
        $tables = $this->parse(<<<'SQL'
            -- PostgreSQL database dump
            CREATE TABLE public.first (id integer);
            --don't include archived data
            CREATE TABLE public.later (id integer);
            SQL)->tables;

        $this->assertSame(['first', 'later'], \array_keys($tables));
    }

    #[Test]
    public function it_keeps_ddl_after_pg_backtick_operators(): void
    {
        $tables = $this->parse(<<<'SQL'
            -- PostgreSQL database dump
            CREATE OPERATOR public.` (FUNCTION = pg_catalog.int4eq, LEFTARG = integer, RIGHTARG = integer);
            CREATE TABLE public.later (id integer);
            SQL)->tables;

        $this->assertSame(['later'], \array_keys($tables));
    }

    #[Test]
    public function it_preserves_mysql_column_types_with_alter_placement(): void
    {
        $columns = $this->parse(<<<'SQL'
            SET SESSION sql_mode = 'ANSI_QUOTES';
            CREATE TABLE flags (enabled TINYINT(1), other INT, original TINYINT(1));
            ALTER TABLE flags MODIFY COLUMN enabled TINYINT(1)AFTER`other`,
                CHANGE COLUMN original renamed TINYINT(1) FIRST,
                ADD COLUMN fresh TINYINT(1) AFTER"renamed";
            SQL)->tables['flags']->columns;

        $this->assertSame(
            [SchemaColumn::TYPE_BOOL, SchemaColumn::TYPE_BOOL, SchemaColumn::TYPE_BOOL],
            [$columns['enabled']->type, $columns['renamed']->type, $columns['fresh']->type],
        );
    }

    #[Test]
    public function it_keeps_long_quoted_identifiers(): void
    {
        $name = \str_repeat('a', 10000);

        $this->assertSame($name, \array_key_first($this->parse('CREATE TABLE "' . $name . '" (id INTEGER);')->tables));
    }

    #[Test]
    public function it_resolves_names_conservatively_and_distinguishes_literal_defaults(): void
    {
        $tables = $this->parse(<<<'SQL'
            CREATE TABLE Names (
                ID INT, Code TEXT, Loose, Label TEXT, Phrase TEXT DEFAULT 'foo' || 'bar',
                "Tag" TEXT, "tag" INT, PRIMARY KEY (id)
            );
            ALTER TABLE names MODIFY id BIGINT UNSIGNED, CHANGE CODE title VARCHAR(40) NOT NULL,
                ADD COLUMN payload, ADD flag NOT NULL, ALTER LABEL SET DEFAULT 'one' || 'two',
                ALTER "Tag" SET DEFAULT 'it''s a literal', DROP TAG;
            SQL)->tables;

        $columns = $tables['Names']->columns;
        $this->assertSame(['Loose', 'Label', 'Phrase', 'Tag', 'tag', 'id', 'title', 'payload', 'flag'], \array_keys($columns));
        $this->assertFalse($columns['id']->nullable);
        $this->assertTrue($columns['id']->unsigned);
        $this->assertFalse($columns['title']->nullable);
        $this->assertSame(SchemaColumn::TYPE_MIXED, $columns['Loose']->type);
        $this->assertSame(SchemaColumn::TYPE_MIXED, $columns['payload']->type);
        $this->assertTrue($columns['payload']->nullable);
        $this->assertFalse($columns['flag']->nullable);
        $this->assertFalse($columns['Label']->default->resolvable ?? true);
        $this->assertFalse($columns['Phrase']->default->resolvable ?? true);
        $this->assertSame("it's a literal", $columns['Tag']->default->value ?? null);
        $this->assertNull($columns['tag']->default);
    }

    // ──────────────────────────────────────────────────
    // Malformed SQL resilience
    // ──────────────────────────────────────────────────

    #[Test]
    public function it_handles_unbalanced_parentheses_gracefully(): void
    {
        // Truncated SQL — opening paren never closed
        $sql = <<<'SQL'
            CREATE TABLE `broken` (
              `id` bigint unsigned NOT NULL,
              `name` varchar(255) NOT NULL
            SQL;

        $schema = $this->parse($sql);

        // extractParenBody returns null → table skipped, no crash
        $this->assertCount(0, $schema->tables);
    }

    #[Test]
    public function it_skips_malformed_table_and_continues_parsing(): void
    {
        // First table is malformed (unclosed), second is valid
        $sql = <<<'SQL'
            CREATE TABLE `broken` (
              `id` bigint unsigned NOT NULL;
            CREATE TABLE `valid` (
              `id` bigint unsigned NOT NULL,
              `name` varchar(255) NOT NULL
            );
            SQL;

        $schema = $this->parse($sql);

        // Malformed table skipped, valid table parsed
        $this->assertArrayNotHasKey('broken', $schema->tables);
        $this->assertArrayHasKey('valid', $schema->tables);
        $this->assertCount(2, $schema->tables['valid']->columns);
    }

    #[Test]
    public function it_handles_completely_empty_create_table(): void
    {
        $sql = "CREATE TABLE `empty` ();";

        $schema = $this->parse($sql);
        $this->assertArrayHasKey('empty', $schema->tables);
        $this->assertCount(0, $schema->tables['empty']->columns);
    }
}
