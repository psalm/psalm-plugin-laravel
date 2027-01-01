<?php

declare(strict_types=1);

// The plugin knows the class of the service, so with it strlen() gets an InvalidArgument.
function probe(\Illuminate\Foundation\Application $app): int
{
    return \strlen($app->make('files'));
}
