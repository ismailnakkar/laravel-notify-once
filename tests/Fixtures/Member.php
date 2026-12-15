<?php

declare(strict_types=1);

namespace NotifyOnce\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

final class Member extends Model
{
    use Notifiable;

    public $timestamps = false;

    protected $guarded = [];
}
