<?php

declare(strict_types=1);

namespace NotifyOnce\Tests;

use DateInterval;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use LogicException;
use NotifyOnce\Tests\Fixtures\BrokenStore;
use NotifyOnce\Tests\Fixtures\JobFailed;
use NotifyOnce\Tests\Fixtures\LimitReached;
use NotifyOnce\Tests\Fixtures\Member;
use NotifyOnce\Tests\Fixtures\QueuedLimitReached;
use NotifyOnce\Tests\Fixtures\RunningOutStore;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class SentOnceTest extends TestCase
{
    #[Test]
    public function a_notification_is_sent_once_per_window(): void
    {
        $member = $this->member();

        $member->notify(new LimitReached);
        $member->notify(new LimitReached);
        $member->notify(new LimitReached);

        $this->assertSame(['member:1'], $this->mail->recipients());
    }

    #[Test]
    public function the_next_window_sends_again(): void
    {
        $member = $this->member();

        $member->notify(new LimitReached(until: 3600));
        $this->travel(3599)->seconds();
        $member->notify(new LimitReached(until: 3600));
        $this->travel(1)->seconds();
        $member->notify(new LimitReached(until: 3600));

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function a_window_may_end_at_a_date(): void
    {
        $this->freezeTime();
        $member = $this->member();
        $until = Date::now()->endOfDay();

        $member->notify(new LimitReached(until: $until));
        $this->travelTo($until);
        $member->notify(new LimitReached(until: $until));
        $this->travelTo($until->copy()->addSecond());
        $member->notify(new LimitReached(until: Date::now()->endOfDay()));

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function a_window_may_be_a_length(): void
    {
        $member = $this->member();

        $member->notify(new LimitReached(until: new DateInterval('PT1H')));
        $this->travel(59)->minutes();
        $member->notify(new LimitReached(until: new DateInterval('PT1H')));
        $this->travel(1)->minutes();
        $member->notify(new LimitReached(until: new DateInterval('PT1H')));

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function a_window_already_over_still_holds_a_repeat_back_for_a_second(): void
    {
        $this->freezeTime();
        $member = $this->member();

        $member->notify(new LimitReached(until: Date::now()->subMinute()));
        $member->notify(new LimitReached(until: 0));
        $this->travel(1)->seconds();
        $member->notify(new LimitReached(until: 0));

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function each_key_has_its_own_window(): void
    {
        $member = $this->member();

        $member->notify(new LimitReached(about: '2026-12-15'));
        $member->notify(new LimitReached(about: '2026-12-16'));
        $member->notify(new LimitReached(about: '2026-12-16'));

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function each_notification_class_has_its_own_keys(): void
    {
        $member = $this->member();

        $member->notify(new LimitReached(about: 'same'));
        $member->notify(new JobFailed(about: 'same'));

        $this->assertSame([LimitReached::class, JobFailed::class], array_column($this->mail->sent, 'notification'));
    }

    #[Test]
    public function each_notifiable_has_its_own_window(): void
    {
        $this->member(1)->notify(new LimitReached);
        $this->member(2)->notify(new LimitReached);
        $this->member(1)->notify(new LimitReached);
        $this->member(2)->notify(new LimitReached);

        $this->assertSame(['member:1', 'member:2'], $this->mail->recipients());
    }

    #[Test]
    public function one_send_to_several_notifiables_reaches_each_once(): void
    {
        $admins = [$this->member(1), $this->member(2), $this->member(3)];

        Notification::send($admins, new LimitReached(about: 'App\Jobs\ProcessReceipt'));
        Notification::send($admins, new LimitReached(about: 'App\Jobs\ProcessReceipt'));

        $this->assertSame(['member:1', 'member:2', 'member:3'], $this->mail->recipients());
    }

    #[Test]
    public function every_channel_of_the_send_that_took_the_mark_goes_out(): void
    {
        $member = $this->member();

        $member->notify(new LimitReached(channels: ['mail', 'sms']));
        $member->notify(new LimitReached(channels: ['mail', 'sms']));

        $this->assertCount(1, $this->mail->sent);
        $this->assertCount(1, $this->sms->sent);
        $this->assertSame($this->mail->sent[0]['id'], $this->sms->sent[0]['id']);
    }

    #[Test]
    public function an_on_demand_route_is_told_apart_by_its_routes(): void
    {
        Notification::route('mail', 'a@example.com')->notify(new LimitReached);
        Notification::route('mail', 'b@example.com')->notify(new LimitReached);
        Notification::route('mail', 'a@example.com')->notify(new LimitReached);

        $this->assertSame(['route:a@example.com', 'route:b@example.com'], $this->mail->recipients());
    }

    #[Test]
    public function a_notifiable_that_cannot_be_told_apart_is_refused(): void
    {
        $this->expectException(LogicException::class);

        app(ChannelManager::class)->sendNow(new class
        {
            public function routeNotificationFor(string $channel): string
            {
                return 'someone@example.com';
            }
        }, new LimitReached);
    }

    #[Test]
    public function a_model_without_a_key_is_refused(): void
    {
        $this->expectException(LogicException::class);

        new Member()->notify(new LimitReached);
    }

    #[Test]
    public function a_notification_without_an_id_is_refused(): void
    {
        $this->expectException(LogicException::class);

        new LimitReached()->shouldSend($this->member(), 'mail');
    }

    #[Test]
    public function a_queued_notification_is_sent_once_per_window(): void
    {
        $member = $this->member();

        $member->notify(new QueuedLimitReached);
        $member->notify(new QueuedLimitReached);

        $this->assertSame(['member:1'], $this->mail->recipients());
    }

    #[Test]
    public function a_retry_of_the_notification_that_took_the_mark_still_sends(): void
    {
        Queue::fake();
        $member = $this->member();
        $member->notify(new QueuedLimitReached);
        $member->notify(new QueuedLimitReached);
        [$first, $second] = $this->pushedJobs();

        $this->mail->failNext();
        $this->runAttempt($first, expectFailure: true);
        $this->runAttempt($second);
        $this->runAttempt($first);

        $this->assertCount(1, $this->mail->sent);
        $this->assertSame($first->notification->id, $this->mail->sent[0]['id']);
    }

    #[Test]
    public function a_retry_after_its_window_ended_opens_the_next_one(): void
    {
        Queue::fake();
        $member = $this->member();
        $member->notify(new QueuedLimitReached(until: 60));
        $member->notify(new QueuedLimitReached(until: 60));
        [$first, $second] = $this->pushedJobs();

        $this->mail->failNext();
        $this->runAttempt($first, expectFailure: true);
        $this->travel(61)->seconds();
        $this->runAttempt($first);
        $this->runAttempt($second);

        $this->assertSame([$first->notification->id], array_column($this->mail->sent, 'id'));
    }

    #[Test]
    public function marks_live_in_the_configured_store(): void
    {
        config(['cache.stores.marks' => ['driver' => 'array'], 'notify-once.store' => 'marks']);
        $member = $this->member();

        $member->notify(new LimitReached);
        Cache::store()->flush();
        $member->notify(new LimitReached);
        $this->assertCount(1, $this->mail->sent);

        Cache::store('marks')->flush();
        $member->notify(new LimitReached);
        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function marks_are_kept_under_the_configured_prefix(): void
    {
        $member = $this->member();

        config(['notify-once.prefix' => 'first:']);
        $member->notify(new LimitReached);
        config(['notify-once.prefix' => 'second:']);
        $member->notify(new LimitReached);
        $member->notify(new LimitReached);

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function a_store_that_is_not_configured_throws(): void
    {
        config(['notify-once.store' => 'missing']);

        $this->expectException(InvalidArgumentException::class);

        $this->member()->notify(new LimitReached);
    }

    #[Test]
    public function a_cache_that_is_down_is_reported_and_the_notification_sent(): void
    {
        Exceptions::fake();
        Cache::extend('broken', fn (): CacheRepository => new Repository(new BrokenStore));
        config(['cache.stores.broken' => ['driver' => 'broken'], 'notify-once.store' => 'broken']);
        $member = $this->member();

        $member->notify(new LimitReached);
        $member->notify(new LimitReached);

        $this->assertCount(2, $this->mail->sent);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The cache is down.');
    }

    #[Test]
    public function a_mark_that_runs_out_as_it_is_read_lets_the_next_window_open(): void
    {
        $store = new RunningOutStore;
        Cache::extend('running-out', fn (): CacheRepository => new Repository($store));
        config(['cache.stores.running-out' => ['driver' => 'running-out'], 'notify-once.store' => 'running-out']);
        $member = $this->member();

        $member->notify(new LimitReached);
        $store->runOutOnNextRead();
        $member->notify(new LimitReached);
        $this->assertCount(2, $this->mail->sent);

        $member->notify(new LimitReached);

        $this->assertCount(2, $this->mail->sent);
    }

    #[Test]
    public function the_notification_fake_sees_the_window(): void
    {
        Notification::fake();
        $member = $this->member();

        $member->notify(new LimitReached);
        $member->notify(new LimitReached);

        Notification::assertSentToTimes($member, LimitReached::class, 1);
    }

    /** @return array<int, SendQueuedNotifications> */
    private function pushedJobs(): array
    {
        return Queue::pushed(SendQueuedNotifications::class)
            ->filter(fn (mixed $job): bool => $job instanceof SendQueuedNotifications)
            ->values()
            ->all();
    }

    /** One attempt of a queued job, from its payload as a worker reads it. */
    private function runAttempt(SendQueuedNotifications $job, bool $expectFailure = false): void
    {
        $job = unserialize(serialize($job));
        $this->assertInstanceOf(SendQueuedNotifications::class, $job);

        try {
            $job->handle(app(ChannelManager::class));
        } catch (RuntimeException $e) {
            $this->assertTrue($expectFailure, $e->getMessage());

            return;
        }

        $this->assertFalse($expectFailure, 'The attempt was meant to fail.');
    }
}
