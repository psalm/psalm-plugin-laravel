<?php
// psalm-tester: requires laravel/framework <13
declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * Companion to DbCursorFetchUsingTest.phpt (#1375): on Laravel 12 the select family
 * (DB::select()/selectResultSets()/cursor(), Connection::select()/selectResultSets()/cursor())
 * has no $fetchUsing 4th param (`stubs/13/` does not load below Laravel 13). A 4-arg call must
 * report TooManyArguments, matching what the Laravel 12 runtime itself raises as ArgumentCountError.
 *
 * Also pins that the 3-arg cursor() call's return stays Generator<int, stdClass> on Laravel 12
 * too: the value type is not version-dependent (only the $fetchUsing param is), so it must not
 * regress to bare Generator when the common stub's parameter list is kept at 3-arg.
 */
function db_select_family_rejects_fetch_using_below_13(): void
{
    DB::cursor('select * from users', [], true, [\PDO::FETCH_ASSOC]); // error: TooManyArguments "Too many arguments for Illuminate\Support\Facades\DB::cursor - expecting 3 but saw 4"

    $_cursorRows = DB::cursor('select 1');
                                                                          

    DB::select('select * from users', [], true, [\PDO::FETCH_ASSOC]); \Psalm\Testing\assertType('Generator<int, stdClass>', $_cursorRows); // error: TooManyArguments "Too many arguments for Illuminate\Support\Facades\DB::select - expecting 3 but saw 4"

    DB::selectResultSets('select 1; select 2', [], true, [\PDO::FETCH_ASSOC]); // error: TooManyArguments "Too many arguments for Illuminate\Support\Facades\DB::selectResultSets - expecting 3 but saw 4"

    $connection = DB::connection();

    $connection->cursor('select * from users', [], true, [\PDO::FETCH_ASSOC]); // error: TooManyArguments "Too many arguments for method Illuminate\Database\Connection::cursor - saw 4"

    $connection->select('select * from users', [], true, [\PDO::FETCH_ASSOC]); // error: TooManyArguments "Too many arguments for method Illuminate\Database\Connection::select - saw 4"

    $connection->selectResultSets('select 1; select 2', [], true, [\PDO::FETCH_ASSOC]); // error: TooManyArguments "Too many arguments for method Illuminate\Database\Connection::selectresultsets - saw 4"
}
?>
