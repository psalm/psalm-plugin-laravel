<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** `db:seed` runs it by default, so no code names it. */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CalledFromDatabaseSeeder::class);
    }
}

final class CalledFromDatabaseSeeder extends Seeder
{
    public function run(): void {}
}
