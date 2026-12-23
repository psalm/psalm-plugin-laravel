<?php declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use function Psalm\Testing\assertType;

function http_factory_forwards_to_pending_request(Factory $http): void
{
    $_response = $http->get('https://example.com');

    $_status = $http->testHttpFacadeMacro('https://example.com');
    assertType('Response', $_response);

    $http->definitelyNotAMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Http\Client\Factory::definitelynotamethod does not exist"
    assertType('int', $_status);
}
?>
