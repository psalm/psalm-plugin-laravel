<?php declare(strict_types=1);

use Illuminate\Notifications\Notification;
use function Psalm\Testing\assertType;

// NotificationSender assigns the UUID at send time; before that the property is unset.

function ensure_id(Notification $notification): string
{
    $id = $notification->id;
    assertType('null|string', $id);

    return $id ?? 'pending';
}
?>
