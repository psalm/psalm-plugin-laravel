<?php declare(strict_types=1);

use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Database\Schema\ForeignKeyDefinition;

// onDelete()/onUpdate() are stubbed to enforce literal unions the vendor @method tags do not (vendor: `string`).
// lock() and after() are not stubbed: their rejection proves the vendor @method tags are enforced.
// indexed() is not a Laravel modifier (Fluent::__call() silently stores it); the vendor @method tags
// seal the class, so it is reported.
function rejected(ColumnDefinition $c, ForeignKeyDefinition $f): void {
    $c->lock('bogus'); // error: InvalidArgument "Argument 1 of lock expects 'default'|'exclusive'|'none'|'shared', but 'bogus' provided"
    $f->lock('bogus'); // error: InvalidArgument "Argument 1 of lock expects 'default'|'exclusive'|'none'|'shared', but 'bogus' provided"
    $f->onDelete('bogus'); // error: InvalidArgument "Argument 1 of Illuminate\Database\Schema\ForeignKeyDefinition::onDelete expects 'cascade'|'no action'|'restrict'|'set null', but 'bogus' provided"
    $f->onUpdate('bogus'); // error: InvalidArgument "Argument 1 of Illuminate\Database\Schema\ForeignKeyDefinition::onUpdate expects 'cascade'|'no action'|'restrict'|'set null', but 'bogus' provided"
    $c->after(1); // error: InvalidArgument "Argument 1 of after expects string, but 1 provided"
    $c->indexed(); // error: UndefinedMagicMethod "Magic method Illuminate\Database\Schema\ColumnDefinition::indexed does not exist"
}
?>
