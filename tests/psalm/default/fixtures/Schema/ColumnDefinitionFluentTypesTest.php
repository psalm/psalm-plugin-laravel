<?php declare(strict_types=1);

use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Database\Schema\ForeignKeyDefinition;

// The fluent methods come from the vendor class-level @method tags; only onDelete()/onUpdate()
// are stubbed. Pins that the slim stub re-declaration keeps the reflected @method list resolvable
// and that chains keep their receiver type.
function fluentChains(ColumnDefinition $c, ForeignKeyDefinition $f): void {
    $_nullable = $c->nullable();
                                                                

    $_afterNullable = $c->after('x')->nullable(false); \Psalm\Testing\assertType('ColumnDefinition', $_nullable);
                                                                     

    $_defaultUnique = $c->default(1)->unique(); \Psalm\Testing\assertType('ColumnDefinition', $_afterNullable);
                                                                     

    // Stubbed method: the chain continues into vendor @method tags.
    $_lockThenNullable = $c->lock('none')->nullable(); \Psalm\Testing\assertType('ColumnDefinition', $_defaultUnique);
                                                                        

    // length() is undocumented in vendor @method but works through Fluent::__call(); stubbed.
    $_lengthThenNullable = $c->length(50)->nullable(); \Psalm\Testing\assertType('ColumnDefinition', $_lockThenNullable);
                                                                          

    $_on = $f->on('t'); \Psalm\Testing\assertType('ColumnDefinition', $_lengthThenNullable);
                                                              

    $_references = $f->references(['a']); \Psalm\Testing\assertType('ForeignKeyDefinition', $_on);
                                                                      

    $_chain = $f->on('t')->references(['a'])->cascadeOnUpdate(); \Psalm\Testing\assertType('ForeignKeyDefinition', $_references);
                                                                 

    $_onDelete = $f->onDelete('set null'); \Psalm\Testing\assertType('ForeignKeyDefinition', $_chain);
                                                                    

    $_lock = $f->lock('shared')->deferrable(); \Psalm\Testing\assertType('ForeignKeyDefinition', $_onDelete);
                                                                 \Psalm\Testing\assertType('ForeignKeyDefinition', $_lock);
}
?>
