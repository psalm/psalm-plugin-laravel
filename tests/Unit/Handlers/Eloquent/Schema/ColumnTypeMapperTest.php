<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistryBuilder;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\ColumnTypeMapper;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumn;

#[CoversClass(ColumnTypeMapper::class)]
final class ColumnTypeMapperTest extends TestCase
{
    #[Test]
    public function year_column_reads_as_int_or_numeric_string(): void
    {
        $column = ModelMetadataRegistryBuilder::buildColumnInfo(new SchemaColumn('founded_in', SchemaColumn::TYPE_YEAR));

        $this->assertSame('int|numeric-string', ColumnTypeMapper::mapBaseType($column)->getId());
        $this->assertSame('int|numeric-string', ColumnTypeMapper::mapRawType($column)->getId());
    }
}
