<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

final class Post extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['user_id' => 'integer', 'options' => 'array'];

    /** Its author: a model no resource shows. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The post it follows up: a model a resource shows, so seen through its policy's scope. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'noteable');
    }
}
