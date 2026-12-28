<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

/** Custom channels: ChannelManager builds the class that `via()` names or calls the `extend()` factory, then NotificationSender calls send(). */
final class PushChannel
{
    public function __construct(private readonly InjectedIntoChannel $gateway) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $this->gateway->push($notifiable::class . $notification::class);
    }

    public function neverCalled(): void {}
}

final class InjectedIntoChannel
{
    public function __construct() {}

    public function push(string $payload): void
    {
        \assert($payload !== '');
    }
}

final class LooseChannel
{
    /**
     * @param mixed $notifiable
     * @param mixed $notification
     */
    public function send($notifiable, $notification): void
    {
        \assert($notifiable !== $notification);
    }
}

final class SmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        \assert($notifiable !== $notification);
    }
}

final class RecipientNamedChannel
{
    public function send(object $recipient, Notification $notification): string
    {
        return $recipient::class . $notification::class;
    }
}

final class UnnamedChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        \assert($notifiable !== $notification);
    }
}

/** The second parameter is not the notification. */
final class MessageSender
{
    public function send(object $notifiable, string $message): void
    {
        \assert($notifiable::class !== $message);
    }
}

final class PushNotification extends Notification
{
    /** @return list<class-string> */
    public function via(): array
    {
        return [PushChannel::class];
    }
}

final class LooseNotification extends Notification
{
    /** @return class-string */
    public function via(): string
    {
        return LooseChannel::class;
    }
}

final class ChannelRecipient
{
    /** @return class-string */
    public function preferredChannel(): string
    {
        return RecipientNamedChannel::class;
    }
}

function consumeNotificationChannels(): array
{
    Notifications::extend('sms', static fn(): SmsChannel => new SmsChannel());

    return [
        PushNotification::class,
        LooseNotification::class,
        (new ChannelRecipient())->preferredChannel(),
        MessageSender::class,
    ];
}
