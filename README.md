# laravel-notify-once

A Laravel notification a notifiable gets once per key and window: the day's first "limit reached" mail, one alert per
failing job an hour. The notification's own `shouldSend()` takes an atomic cache mark holding the notification's id,
so a burst of sends from parallel requests or workers delivers one, while a queued retry of the one that took the mark
still goes out.

```php
use DateTimeInterface;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use NotifyOnce\Contracts\SendsOnce;
use NotifyOnce\SentOnce;

class DailyLimitReached extends Notification implements SendsOnce
{
    use SentOnce;

    public function __construct(private readonly string $day) {}

    public function onceKey(object $notifiable): string
    {
        return $this->day;
    }

    public function onceUntil(object $notifiable): DateTimeInterface
    {
        return Date::parse($this->day)->endOfDay();
    }

    // via(), toMail() ...
}

$member->notify(new DailyLimitReached(Date::now()->toDateString())); // sent
$member->notify(new DailyLimitReached(Date::now()->toDateString())); // dropped until the day ends
```

## Install

Needs PHP 8.4+, Laravel 13.10+, and a cache store every server and queue worker shares.

```bash
composer require ismailnakkar/laravel-notify-once
```

The service provider is auto-discovered. Publish the config to change the store or the prefix:

```bash
php artisan vendor:publish --tag=notify-once-config
```

## Use

A notification implements `NotifyOnce\Contracts\SendsOnce` and uses the `NotifyOnce\SentOnce` trait, which is its
`shouldSend()`:

| Method                                    | Answers                                                                         |
|-------------------------------------------|---------------------------------------------------------------------------------|
| `onceKey(object $notifiable): string`     | What it is once about: a day, a job's name, a submission.                       |
| `onceUntil(object $notifiable)`           | When the window ends: a `DateTimeInterface`, a `DateInterval` from now, or whole seconds from now (`int`). |

- **Per notification class and notifiable.** The mark is the notification's class, the notifiable and `onceKey()`
  together, so the key names neither: `'today'` in one class never holds back another class, and one send to several
  admins reaches each of them once. Laravel gives a notification a new id per notifiable, so a mark shared by several
  would let only the first through: the package keys it per notifiable for you.
- **Who can be told apart.** An Eloquent model (its morph class and key) or an on-demand route
  (`Notification::route()`, by its routes). Any other notifiable, or a model without a key, throws a `LogicException`.
- **The window starts at the first send.** A key that names its own period (a day, a submission) and a window that
  ends with it make "once per day"; a fixed length (`3600`) makes "once an hour after the first".
- **At least a second.** A window that has already ended, or ends within the second, still holds back a repeat for
  one second, so a burst at 23:59:59 sends one notification, never none.
- **Queued notifications are marked on the worker.** Laravel asks `shouldSend()` when the notification is about to go
  out, so for a queued one that is the worker, maybe later than the send. Build anything time-bound into the
  notification when it is made (`new DailyLimitReached($today)`), never read the clock in `onceKey()`, or a
  notification queued at 23:59 would be marked as the next day's.
- **Retries and channels.** Laravel keeps a notification's id through the queue and shares it across its channels, and
  the mark holds that id: every channel of the send that took the mark goes out, and so does each retry of it, while
  another notification with the same key waits for the next window. A retry after the window has ended opens the next
  one.
- **A taken mark stays.** The mark is taken before the channel sends. A send that fails for good, or that a
  `NotificationSending` listener vetoes after `shouldSend()`, keeps its mark until the window ends; only a retry of the
  same notification goes out in it.
- **A cache that fails sends.** An exception from the store is reported with `report()` and the notification sent: a
  duplicate beats a lost alert. A store name that isn't configured throws, as any misconfigured store does.

A notification with a condition of its own checks it first, then claims, so a notification that its own condition
drops takes no mark:

```php
use NotifyOnce\NotifyOnce;

public function shouldSend(object $notifiable, string $channel): bool
{
    return $this->invoice->isUnpaid() && app(NotifyOnce::class)->claim($this, $notifiable);
}
```

`NotifyOnce::claim()` is only for `shouldSend()`: it throws a `LogicException` for a notification Laravel has not yet
given an id.

## Configuration

| Key      | Default          | What it does                                                                                                  |
|----------|------------------|---------------------------------------------------------------------------------------------------------------|
| `store`  | `null`           | The cache store that keeps the marks; `null` is the app's default. Every server and worker must share it: never `array`. A store that is flushed or evicts early lets a repeat through. |
| `prefix` | `'notify-once:'` | Put in front of every mark's key, which is otherwise a hash.                                                  |

Laravel's `add()` is atomic on the Redis, Memcached, database, DynamoDB and file stores.

## Testing your app

Marks live in the configured store, which is `array` in a usual test suite: each test starts with none. Under
`Notification::fake()` the fake asks `shouldSend()` too, so `assertSentToTimes($member, DailyLimitReached::class, 1)`
sees the window. The fake gives a notification object one id and keeps it, so send a new instance each time: the same
object sent twice counts as a retry of itself.

To open the next window, travel past it (`$this->travel(1)->days()`) or flush the store.

## Development

`composer check` runs Pint (`--test`), PHPStan with Larastan, then PHPUnit on Orchestra Testbench. The suite needs
`pdo_sqlite`: a queued notification carries its notifiable by key, so the tests keep their members in an in-memory
SQLite table.

## Upgrading

### From 0.1

0.2 requires Laravel 13.10 or newer; nothing else changes.

## Licence

MIT.
