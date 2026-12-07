<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

final class Post extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['user_id' => 'integer', 'options' => 'array'];

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'noteable');
    }
}
