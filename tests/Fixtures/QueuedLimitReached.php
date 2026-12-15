<?php

declare(strict_types=1);

namespace NotifyOnce\Tests\Fixtures;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class QueuedLimitReached extends LimitReached implements ShouldQueue
{
    use Queueable;
}
