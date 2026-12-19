<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;

/**
 * Tests that Schema::connection('mysql')->create/table/drop calls are recognized.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/522
 */
#[CoversClass(SchemaAggregator::class)]
final class ConnectionChainingTest extends AbstractSchemaAggregatorTestCase
{
    #[Test]
    public function it_detects_columns_from_connection_chained_create(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::connection('mysql')->create('users', function (Blueprint $table): void {
                        $table->id();
                        $table->string('name');
                        $table->string('email');
                        $table->timestamps();
                    });
                }
            };
            PHP);

        $table = $schema->findTable('mysql', 'users');
        $this->assertNotNull($table);
        $this->assertTableHasNotNullableColumnOfType('id', 'int', $table);
        $this->assertTableHasNotNullableColumnOfType('name', 'string', $table);
        $this->assertTableHasNotNullableColumnOfType('email', 'string', $table);
        $this->assertTableHasNullableColumnOfType('created_at', 'string', $table);
        // `mysql` may be the default connection: a default-connection reader still finds the only copy.
        $this->assertSame($table, $schema->findTable(null, 'users'));
    }

    #[Test]
    public function a_named_connection_drop_keeps_a_default_table_known_limitation(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('users', function (Blueprint $table): void {
                        $table->id();
                    });

                    Schema::connection('mysql')->dropIfExists('users');
                }
            };
            PHP);

        // Known limitation, see SchemaAggregator::dropTable(): `mysql` may be the default connection.
        $this->assertArrayHasKey('users', $schema->tables);
    }
}
