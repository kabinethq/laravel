<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/** A post whose model has defaults, the JSON one as the column stores it. */
final class DefaultedPost extends Model
{
    public $timestamps = false;

    protected $table = 'posts';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'options' => '{}'];

    protected $casts = ['options' => 'array'];
}
