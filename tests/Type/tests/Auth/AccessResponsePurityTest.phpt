--FILE--
<?php declare(strict_types=1);

namespace App\Policies;

use Illuminate\Auth\Access\Response;

function discarded(bool $allowed): Response
{
    if (!$allowed) {
        Response::deny('Not yours.');
        Response::denyWithStatus(403);
        Response::denyAsNotFound();
    }
    Response::allow();

    return Response::allow();
}

/** @psalm-pure */
function pureCaller(bool $allowed): Response
{
    return $allowed ? Response::allow() : Response::denyAsNotFound('Missing.');
}

final class PostPolicy
{
    /** @psalm-mutation-free */
    public function view(bool $owner): Response
    {
        return $owner ? Response::allow() : Response::denyWithStatus(403, 'Not yours.');
    }
}
?>
--EXPECTF--
UnusedMethodCall on line %d: The call to Illuminate\Auth\Access\Response::deny is not used
UnusedMethodCall on line %d: The call to Illuminate\Auth\Access\Response::denyWithStatus is not used
UnusedMethodCall on line %d: The call to Illuminate\Auth\Access\Response::denyAsNotFound is not used
UnusedMethodCall on line %d: The call to Illuminate\Auth\Access\Response::allow is not used
