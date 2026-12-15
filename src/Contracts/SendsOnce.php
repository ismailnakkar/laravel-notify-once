<?php

declare(strict_types=1);

namespace NotifyOnce\Contracts;

use DateInterval;
use DateTimeInterface;

/** A notification a notifiable gets once per key and window. */
interface SendsOnce
{
    /**
     * What the notification is once about for this notifiable: a day, a job's name, a submission. The notification's
     * class and the notifiable are part of the mark already, so the key names neither.
     */
    public function onceKey(object $notifiable): string;

    /** When the window ends: a date, a length from now, or whole seconds from now. */
    public function onceUntil(object $notifiable): DateTimeInterface|DateInterval|int;
}
