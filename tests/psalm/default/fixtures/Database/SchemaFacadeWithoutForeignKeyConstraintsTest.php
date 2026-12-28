<?php
// psalm-tester: requires laravel/framework >=12.50.0
declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/** The generic callback of Builder::withoutForeignKeyConstraints() is inferred through the mixin. */
function schema_facade_without_foreign_key_constraints_infers_the_callback_return(): int
{
    return Schema::withoutForeignKeyConstraints(static fn (): int => 1);
}
?>
