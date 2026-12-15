<?php

declare(strict_types=1);

namespace NotifyOnce\Tests\Fixtures;

use Illuminate\Contracts\Cache\Store;
use RuntimeException;

/** A cache that is down: every call throws. */
final class BrokenStore implements Store
{
    public function get($key): never
    {
        $this->fail();
    }

    /** @param  array<array-key, mixed>  $keys */
    public function many(array $keys): never
    {
        $this->fail();
    }

    public function put($key, $value, $seconds): never
    {
        $this->fail();
    }

    /** @param  array<array-key, mixed>  $values */
    public function putMany(array $values, $seconds): never
    {
        $this->fail();
    }

    public function increment($key, $value = 1): never
    {
        $this->fail();
    }

    public function decrement($key, $value = 1): never
    {
        $this->fail();
    }

    public function forever($key, $value): never
    {
        $this->fail();
    }

    public function touch($key, $seconds): never
    {
        $this->fail();
    }

    public function forget($key): never
    {
        $this->fail();
    }

    public function flush(): never
    {
        $this->fail();
    }

    public function getPrefix(): string
    {
        return '';
    }

    public function add(string $key, mixed $value, int $seconds): never
    {
        $this->fail();
    }

    private function fail(): never
    {
        throw new RuntimeException('The cache is down.');
    }
}
