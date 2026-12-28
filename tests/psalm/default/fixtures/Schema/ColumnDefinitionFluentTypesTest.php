<?php declare(strict_types=1);

use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Database\Schema\ForeignKeyDefinition;
use function Psalm\Testing\assertType;

// The fluent methods come from the vendor class-level @method tags; only the methods
// Laravel leaves out or types too widely are stubbed. Pins that the slim stub re-declaration keeps the reflected @method list resolvable
// and that chains keep their receiver type.
function fluentChains(ColumnDefinition $c, ForeignKeyDefinition $f): void {
    $_nullable = $c->nullable();

    $_afterNullable = $c->after('x')->nullable(false);
    assertType('ColumnDefinition', $_nullable);

    $_defaultUnique = $c->default(1)->unique();
    assertType('ColumnDefinition', $_afterNullable);

    // Stubbed method: the chain continues into vendor @method tags.
    $_lockThenNullable = $c->lock('none')->nullable();
    assertType('ColumnDefinition', $_defaultUnique);

    // length() is undocumented in vendor @method but works through Fluent::__call(); stubbed.
    $_lengthThenNullable = $c->length(50)->nullable();
    assertType('ColumnDefinition', $_lockThenNullable);

    // The PostgreSQL grammar reads notValid(), but no vendor @method tag lists it; stubbed.
    $_notValid = $f->references('id')->on('t')->notValid()->onDelete('cascade');
    assertType('ColumnDefinition', $_lengthThenNullable);

    $_on = $f->on('t');
    assertType('ForeignKeyDefinition', $_notValid);

    $_references = $f->references(['a']);
    assertType('ForeignKeyDefinition', $_on);

    $_chain = $f->on('t')->references(['a'])->cascadeOnUpdate();
    assertType('ForeignKeyDefinition', $_references);

    $_onDelete = $f->onDelete('set null');
    assertType('ForeignKeyDefinition', $_chain);

    $_lock = $f->lock('shared')->deferrable();
    assertType('ForeignKeyDefinition', $_onDelete);
    assertType('ForeignKeyDefinition', $_lock);
}
?>
