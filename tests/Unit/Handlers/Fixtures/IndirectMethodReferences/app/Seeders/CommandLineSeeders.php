<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Seeders;

use Illuminate\Database\Seeder;

/** Only `db:seed --class` runs it, so no code names it. */
final class DemoSeeder extends Seeder
{
    public function __construct(private readonly DemoRows $rows) {}

    public function run(): void
    {
        $this->rows->insert();
    }

    public function neverCalled(): void {}
}

final class DemoRows
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }

    public function insert(): void {}
}

abstract class ConstructingSeeder extends Seeder
{
    public function __construct(protected readonly InheritedSeederRows $rows) {}
}

final class InheritingSeeder extends ConstructingSeeder
{
    public function run(): void
    {
        $this->rows->insert();
    }
}

final class InheritedSeederRows
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }

    public function insert(): void {}
}

/** Laravel cannot build it, and no seeder extends it. */
abstract class AbandonedSeeder extends Seeder
{
    public function run(): void {}
}
