<?php declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use function Psalm\Testing\assertType;

/** Testbench binds the contract to its own `@internal` handler, whose `report()` would be an InternalMethod here. */
function package_exception_handler(\Throwable $e): void
{
    $_handler = app(ExceptionHandler::class);

    app(ExceptionHandler::class)->report($e);
    assertType('ExceptionHandler', $_handler);
}

/** A concrete that is not `@internal` keeps its name: the contract does not declare this method. */
function package_http_kernel(): void
{
    app()->make(Kernel::class)->prependToMiddlewarePriority(\stdClass::class);
}
?>
