<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class Post extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['user_id' => 'integer'];
}
