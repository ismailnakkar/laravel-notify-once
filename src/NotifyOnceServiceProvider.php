<?php

declare(strict_types=1);

namespace NotifyOnce;

use Illuminate\Support\ServiceProvider;

/** @internal */
final class NotifyOnceServiceProvider extends ServiceProvider
{
    private const string CONFIG = __DIR__ . '/../config/notify-once.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'notify-once');
    }

    public function boot(): void
    {
        $this->publishes([self::CONFIG => config_path('notify-once.php')], 'notify-once-config');
    }
}
