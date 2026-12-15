<?php

declare(strict_types=1);

namespace NotifyOnce\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Schema;
use NotifyOnce\NotifyOnceServiceProvider;
use NotifyOnce\Tests\Fixtures\Member;
use NotifyOnce\Tests\Fixtures\RecordingChannel;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    protected RecordingChannel $mail;

    protected RecordingChannel $sms;

    protected function getPackageProviders($app): array
    {
        return [NotifyOnceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $mail = $this->mail = new RecordingChannel;
        $sms = $this->sms = new RecordingChannel;

        // The manager binds a creator to itself, so each returns a local, never $this.
        $channels = app(ChannelManager::class);
        $channels->extend('mail', fn (): RecordingChannel => $mail);
        $channels->extend('sms', fn (): RecordingChannel => $sms);

        // A queued notification carries its notifiable by key and loads it back on the worker.
        Schema::create('members', function (Blueprint $table): void {
            $table->id();
        });
    }

    protected function member(int $id = 1): Member
    {
        return Member::query()->firstOrCreate(['id' => $id]);
    }
}
