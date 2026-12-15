<?php

declare(strict_types=1);

namespace NotifyOnce;

use Illuminate\Notifications\Notification;
use NotifyOnce\Contracts\SendsOnce;

/**
 * Laravel's shouldSend() for a SendsOnce notification: asked per notifiable and channel, on the queue worker for a
 * queued one, so a mark is taken only when the notification is about to go out.
 *
 * @phpstan-require-extends Notification
 *
 * @phpstan-require-implements SendsOnce
 */
trait SentOnce
{
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return app(NotifyOnce::class)->claim($this, $notifiable);
    }
}
