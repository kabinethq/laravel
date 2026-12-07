<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/** Everyone sees their own posts and anyone's published ones; only the author changes a post. */
final class PostPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Post $post): bool
    {
        return $post->user_id === $user->id || $post->status === 'published';
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Post $post): bool
    {
        return $post->user_id === $user->id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $this->update($user, $post);
    }

    /** `view` as a query: the `orWhere` is what `GateAccess` must keep inside its own group. */
    public function scope(User $user, Builder $query): Builder
    {
        return $query->where('user_id', $user->id)->orWhere('status', 'published');
    }
}
