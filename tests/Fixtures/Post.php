<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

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

    /** The posts that follow it up: a model with defaults of its own. */
    public function followUps(): HasMany
    {
        return $this->hasMany(DefaultedPost::class, 'parent_id');
    }

    /** Posts it links to, each link with its own `pinned` and `quantity`. */
    public function related(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'post_links', 'post_id', 'related_id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'noteable');
    }

    /** One note of its own, edited on its form: a morph-one with a default, as an app's profile is. */
    public function summary(): MorphOne
    {
        return $this->morphOne(Note::class, 'noteable')->withDefault();
    }
}
