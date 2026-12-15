<?php

declare(strict_types=1);

namespace NotifyOnce\Tests\Fixtures;

use Illuminate\Cache\ArrayStore;

/** An array store with an atomic add(), whose next read can find a mark run out just after an add lost to it. */
final class RunningOutStore extends ArrayStore
{
    private bool $runOutOnNextRead = false;

    public function runOutOnNextRead(): void
    {
        $this->runOutOnNextRead = true;
    }

    public function add(string $key, mixed $value, int $seconds): bool
    {
        if (parent::get($key) !== null) {
            return false;
        }

        return $this->put($key, $value, $seconds);
    }

    public function get($key): mixed
    {
        if ($this->runOutOnNextRead) {
            $this->runOutOnNextRead = false;
            $this->forget($key);
        }

        return parent::get($key);
    }
}
