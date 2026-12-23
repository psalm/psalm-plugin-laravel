<?php
// psalm-tester: requires laravel/framework <13.0.0
declare(strict_types=1);

namespace DispatchableEventsNamedArgumentL12;

use Illuminate\Foundation\Events\Dispatchable;

final class Event
{
    use Dispatchable;

    public function __construct(mixed $arguments) {}
}

function eventDispatchDoesNotAcceptNamedArguments(): void
{
    Event::dispatch(arguments: 'event'); // error: InvalidNamedArgument "Parameter $arguments does not exist on function DispatchableEventsNamedArgumentL12\Event::dispatch"
    Event::broadcast(arguments: 'event'); // error: InvalidNamedArgument "Parameter $arguments does not exist on function DispatchableEventsNamedArgumentL12\Event::broadcast"
}
?>
