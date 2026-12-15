<?php

declare(strict_types=1);

namespace NotifyOnce\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use RuntimeException;

/** A channel that keeps what it was handed, and fails the sends it is told to. */
final class RecordingChannel
{
    /** @var list<array{to: string, notification: class-string<Notification>, id: string}> */
    public array $sent = [];

    private int $failures = 0;

    public function failNext(int $times = 1): void
    {
        $this->failures = $times;
    }

    public function send(object $notifiable, Notification $notification): void
    {
        if ($this->failures > 0) {
            $this->failures--;

            throw new RuntimeException('The channel is down.');
        }

        $this->sent[] = [
            'to'           => $this->recipient($notifiable),
            'notification' => $notification::class,
            'id'           => (string)$notification->id,
        ];
    }

    /** @return list<string> */
    public function recipients(): array
    {
        return array_column($this->sent, 'to');
    }

    private function recipient(object $notifiable): string
    {
        return match (true) {
            $notifiable instanceof Model               => 'member:' . $this->scalar($notifiable->getKey()),
            $notifiable instanceof AnonymousNotifiable => 'route:' . $this->scalar($notifiable->routeNotificationFor('mail')),
            default                                    => $notifiable::class,
        };
    }

    private function scalar(mixed $value): string
    {
        return is_int($value) || is_string($value) ? (string)$value : get_debug_type($value);
    }
}
