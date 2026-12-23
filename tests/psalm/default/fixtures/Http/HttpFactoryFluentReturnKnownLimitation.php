<?php declare(strict_types=1);

use Illuminate\Http\Client\Factory;

/**
 * Psalm binds the fluent return to the mixin host instead of the new PendingRequest.
 * See stubs/common/Http/Client/Factory.phpstub and vimeo/psalm#14133.
 */
function http_factory_fluent_return(Factory $http): void
{
    $_pending = $http->retry(2);
                                                       \Psalm\Testing\assertType('Factory', $_pending);
}
?>
