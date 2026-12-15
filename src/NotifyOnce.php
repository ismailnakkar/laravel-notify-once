<?php

declare(strict_types=1);

namespace NotifyOnce;

use DateInterval;
use DateTimeInterface;
use Exception;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use LogicException;
use NotifyOnce\Contracts\SendsOnce;

/**
 * The window's mark: a cache entry, added atomically, that holds the id of the notification that took it. Laravel
 * gives a notification one id per notifiable, shared by its channels and kept through the queue, so the holder's other
 * channels and its queued retries pass while another notification with the same key waits for the next window.
 */
final readonly class NotifyOnce
{
    /** A window lasts at least this long, so one that ends this very second still holds back a repeat in it. */
    private const int SHORTEST_WINDOW_SECONDS = 1;

    private const string HASH_ALGORITHM = 'xxh128';

    public function __construct(
        private CacheFactory $cache,
        private Config $config,
    ) {}

    /**
     * Whether the notification may go to the notifiable now: true when it takes the window's mark or holds it
     * already. A cache that fails is reported and the notification sent, as a duplicate beats a lost one.
     */
    public function claim(Notification&SendsOnce $notification, object $notifiable): bool
    {
        $id = $notification->id;

        if (! is_string($id) || $id === '') {
            throw new LogicException(sprintf(
                '%s has no id yet: claim() is for shouldSend(), which Laravel calls once the notification has one.',
                $notification::class,
            ));
        }

        $key = $this->key($notification, $notifiable);
        $seconds = $this->seconds($notification->onceUntil($notifiable));
        $store = $this->cache->store($this->store());

        try {
            if ($store->add($key, $id, $seconds)) {
                return true;
            }

            $holder = $store->get($key);

            // The mark ran out between the two calls: this notification is the next window's first.
            return $holder === null ? $store->add($key, $id, $seconds) : $holder === $id;
        } catch (Exception $e) {
            report($e);

            return true;
        }
    }

    private function key(Notification&SendsOnce $notification, object $notifiable): string
    {
        return $this->prefix() . hash(self::HASH_ALGORITHM, implode("\0", [
            $notification::class,
            $this->notifiable($notifiable),
            $notification->onceKey($notifiable),
        ]));
    }

    /**
     * Who gets it: Laravel's ids differ per notifiable, so one mark shared by several would let only the first through.
     */
    private function notifiable(object $notifiable): string
    {
        if ($notifiable instanceof Model) {
            $key = $notifiable->getKey();

            if (! is_int($key) && ! is_string($key)) {
                throw new LogicException(sprintf('A %s without a key cannot be told apart.', $notifiable::class));
            }

            return $notifiable->getMorphClass() . ':' . $key;
        }

        if ($notifiable instanceof AnonymousNotifiable) {
            $routes = $notifiable->routes;
            ksort($routes);

            return AnonymousNotifiable::class . ':' . json_encode($routes, JSON_THROW_ON_ERROR);
        }

        throw new LogicException(sprintf(
            'A %s cannot be told apart: send a SendsOnce notification to an Eloquent model or an on-demand route.',
            $notifiable::class,
        ));
    }

    private function seconds(DateTimeInterface|DateInterval|int $until): int
    {
        $now = Date::now();

        $end = match (true) {
            is_int($until)                 => $now->copy()->addSeconds($until),
            $until instanceof DateInterval => $now->copy()->add($until),
            default                        => $until,
        };

        return max(self::SHORTEST_WINDOW_SECONDS, (int)ceil($now->diffInMilliseconds($end, false) / 1000));
    }

    private function store(): ?string
    {
        $store = $this->config->get('notify-once.store');

        return is_string($store) ? $store : null;
    }

    private function prefix(): string
    {
        $prefix = $this->config->get('notify-once.prefix');

        return is_string($prefix) ? $prefix : '';
    }
}
