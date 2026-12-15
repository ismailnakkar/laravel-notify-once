<?php

declare(strict_types=1);

namespace NotifyOnce\Tests\Fixtures;

use DateInterval;
use DateTimeInterface;
use Illuminate\Notifications\Notification;
use NotifyOnce\Contracts\SendsOnce;
use NotifyOnce\SentOnce;

class LimitReached extends Notification implements SendsOnce
{
    use SentOnce;

    /** @param  list<string>  $channels */
    public function __construct(
        public string $about = 'today',
        public DateTimeInterface|DateInterval|int $until = 3600,
        public array $channels = ['mail'],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function onceKey(object $notifiable): string
    {
        return $this->about;
    }

    public function onceUntil(object $notifiable): DateTimeInterface|DateInterval|int
    {
        return $this->until;
    }
}
