<?php declare(strict_types=1);

namespace App\Policies;

use Illuminate\Auth\Access\Response;

function discarded(bool $allowed): Response
{
    if (!$allowed) {
        Response::deny('Not yours.'); // error: UnusedMethodCall "The call to Illuminate\Auth\Access\Response::deny is not used"
        Response::denyWithStatus(403); // error: UnusedMethodCall "The call to Illuminate\Auth\Access\Response::denyWithStatus is not used"
        Response::denyAsNotFound(); // error: UnusedMethodCall "The call to Illuminate\Auth\Access\Response::denyAsNotFound is not used"
    }
    Response::allow(); // error: UnusedMethodCall "The call to Illuminate\Auth\Access\Response::allow is not used"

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
