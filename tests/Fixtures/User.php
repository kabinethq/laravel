<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** `allowed` is what the test panel's `allow()` rule reads. Open, so a package's tests can add to it. */
class User extends Authenticatable
{
    use Notifiable;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = ['allowed' => 'boolean'];
}
