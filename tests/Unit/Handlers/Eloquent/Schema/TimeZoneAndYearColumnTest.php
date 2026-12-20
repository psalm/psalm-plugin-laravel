<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumn;

#[CoversClass(SchemaAggregator::class)]
final class TimeZoneAndYearColumnTest extends AbstractSchemaAggregatorTestCase
{
    #[Test]
    public function year_is_nullable_only_when_declared(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('companies', static function (Blueprint $table) {
                        $table->year('founded_in');
                        $table->year('closed_in')->nullable();
                    });
                }
            };
            PHP);

        $table = $schema->tables['companies'];
        $this->assertTableHasNotNullableColumnOfType('founded_in', SchemaColumn::TYPE_YEAR, $table);
        $this->assertTableHasNullableColumnOfType('closed_in', SchemaColumn::TYPE_YEAR, $table);
    }

    #[Test]
    public function time_zone_columns_are_nullable_only_when_declared(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('events', static function (Blueprint $table) {
                        $table->timeTz('opens_at');
                        $table->timeTz('closes_at')->nullable();
                        $table->timestampTz('starts_at');
                        $table->timestampTz('ends_at')->nullable();
                    });
                }
            };
            PHP);

        $table = $schema->tables['events'];
        $this->assertTableHasNotNullableColumnOfType('opens_at', 'string', $table);
        $this->assertTableHasNullableColumnOfType('closes_at', 'string', $table);
        $this->assertTableHasNotNullableColumnOfType('starts_at', 'string', $table);
        $this->assertTableHasNullableColumnOfType('ends_at', 'string', $table);
    }

    #[Test]
    public function soft_deletes_tz_stays_nullable(): void
    {
        $schema = $this->schemaFromMigration(<<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('posts', static function (Blueprint $table) {
                        $table->softDeletesTz();
                    });
                }
            };
            PHP);

        $this->assertTableHasNullableColumnOfType('deleted_at', 'string', $schema->tables['posts']);
    }
}
