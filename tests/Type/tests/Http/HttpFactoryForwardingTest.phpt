--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

function http_factory_forwards_to_pending_request(Factory $http): void
{
    $_response = $http->get('https://example.com');
    /** @psalm-check-type-exact $_response = Response */

    $_status = $http->testHttpFacadeMacro('https://example.com');
    /** @psalm-check-type-exact $_status = int */

    $http->definitelyNotAMethod();
}
?>
--EXPECTF--
UndefinedMagicMethod on line %d: Magic method Illuminate\Http\Client\Factory::definitelynotamethod does not exist
