--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Database\Schema\ForeignKeyDefinition;

// The fluent methods come from the vendor class-level @method tags; only the methods
// Laravel leaves out or types too widely are stubbed. Pins that the slim stub re-declaration keeps the reflected @method list resolvable
// and that chains keep their receiver type.
function fluentChains(ColumnDefinition $c, ForeignKeyDefinition $f): void {
    $_nullable = $c->nullable();
    /** @psalm-check-type-exact $_nullable = ColumnDefinition */

    $_afterNullable = $c->after('x')->nullable(false);
    /** @psalm-check-type-exact $_afterNullable = ColumnDefinition */

    $_defaultUnique = $c->default(1)->unique();
    /** @psalm-check-type-exact $_defaultUnique = ColumnDefinition */

    // Stubbed method: the chain continues into vendor @method tags.
    $_lockThenNullable = $c->lock('none')->nullable();
    /** @psalm-check-type-exact $_lockThenNullable = ColumnDefinition */

    // length() is undocumented in vendor @method but works through Fluent::__call(); stubbed.
    $_lengthThenNullable = $c->length(50)->nullable();
    /** @psalm-check-type-exact $_lengthThenNullable = ColumnDefinition */

    // The PostgreSQL grammar reads notValid(), but no vendor @method tag lists it; stubbed.
    $_notValid = $f->references('id')->on('t')->notValid()->onDelete('cascade');
    /** @psalm-check-type-exact $_notValid = ForeignKeyDefinition */

    $_on = $f->on('t');
    /** @psalm-check-type-exact $_on = ForeignKeyDefinition */

    $_references = $f->references(['a']);
    /** @psalm-check-type-exact $_references = ForeignKeyDefinition */

    $_chain = $f->on('t')->references(['a'])->cascadeOnUpdate();
    /** @psalm-check-type-exact $_chain = ForeignKeyDefinition */

    $_onDelete = $f->onDelete('set null');
    /** @psalm-check-type-exact $_onDelete = ForeignKeyDefinition */

    $_lock = $f->lock('shared')->deferrable();
    /** @psalm-check-type-exact $_lock = ForeignKeyDefinition */
}
?>
--EXPECTF--
