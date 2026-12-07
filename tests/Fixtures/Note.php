<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class Note extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
