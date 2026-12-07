<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/** Dates as Eloquent casts them: `day` a date, `starts_at` a date-time, plus the timestamps. */
final class Meeting extends Model
{
    protected $guarded = [];

    protected $casts = ['day' => 'date', 'starts_at' => 'datetime'];
}
