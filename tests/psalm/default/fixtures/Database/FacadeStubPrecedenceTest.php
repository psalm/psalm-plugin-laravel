<?php declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use function Psalm\Testing\assertType;

function exact_string(string $value): string
{
    return $value;
}

function database_facade_stub_returns_outrank_generated_pseudo_returns(): void
{
    $_transaction = DB::transaction(static fn (): string => exact_string('done'));

    $_one = DB::selectOne('select 1');
    assertType('string', $_transaction);

    $_scalar = DB::scalar('select 1');
    assertType('null|stdClass', $_one);

    $_rows = DB::select('select 1');
    assertType('null|scalar', $_scalar);

    $_writeRows = DB::selectFromWriteConnection('select 1');
    assertType('list<stdClass>', $_rows);

    $_resultSets = DB::selectResultSets('select 1');
    assertType('list<stdClass>', $_writeRows);
    assertType('list<list<stdClass>>', $_resultSets);
}
?>
