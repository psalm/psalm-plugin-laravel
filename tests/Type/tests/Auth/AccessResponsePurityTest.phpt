--FILE--
<?php declare(strict_types=1);

namespace App\Policies;

use Illuminate\Auth\Access\Response;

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
