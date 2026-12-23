<?php declare(strict_types=1);

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use App\Models\Customer;

/**
 * Query\Builder pagination rows always hydrate as stdClass, so paginate()/
 * simplePaginate()/cursorPaginate() narrow to the concrete Pagination classes
 * with `<int, \stdClass>` instead of the ungenerified/contract vendor returns.
 */
function query_builder_paginate_is_concrete(): void
{
    $_length = DB::table('users')->paginate();
                                                                                  

    $_simple = DB::table('users')->simplePaginate(); \Psalm\Testing\assertType('LengthAwarePaginator<int, \\stdClass>', $_length);
                                                                       

    $_cursor = DB::table('users')->cursorPaginate(); \Psalm\Testing\assertType('Paginator<int, \\stdClass>', $_simple);
                                                                              \Psalm\Testing\assertType('CursorPaginator<int, \\stdClass>', $_cursor);
}

/** Named-argument calls keep working — param names/order/defaults mirror vendor. */
function query_builder_paginate_named_args(): void
{
    $_length = DB::table('users')->paginate(perPage: 25, pageName: 'p', page: 2);
                                                                                  

    $_cursor = DB::table('users')->cursorPaginate(cursorName: 'c'); \Psalm\Testing\assertType('LengthAwarePaginator<int, \\stdClass>', $_length);
                                                                              \Psalm\Testing\assertType('CursorPaginator<int, \\stdClass>', $_cursor);
}

function query_builder_paginate_item_type(): void
{
    foreach (DB::table('users')->paginate() as $key => $row) {
                                                 
                                                       
        echo $key, $row::class; \Psalm\Testing\assertType('int', $key); \Psalm\Testing\assertType('\\stdClass', $row);
    }
}

/** Concrete-only methods (absent from the Pagination contracts) resolve without error. */
function query_builder_paginate_concrete_only_methods(): void
{
    $_links = DB::table('users')->paginate()->linkCollection();
                                                                                             

    $_simple = DB::table('users')->simplePaginate()->hasMorePagesWhen(true); \Psalm\Testing\assertType('\\Illuminate\\Support\\Collection<array-key, mixed>', $_links);
                                                                        \Psalm\Testing\assertType('Paginator<int, \\stdClass>', $_simple);
}

/** Eloquent\Builder::paginate() is untouched — model rows keep their model template. */
function eloquent_builder_paginate_still_model_typed(): void
{
    $_paginator = Customer::query()->paginate();
                                                                                     \Psalm\Testing\assertType('LengthAwarePaginator<int, Customer>', $_paginator);
}
?>
