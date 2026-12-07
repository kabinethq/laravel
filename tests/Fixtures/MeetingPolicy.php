<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

final class MeetingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Meeting $meeting): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return true;
    }

    public function scope(User $user, Builder $query): Builder
    {
        return $query;
    }
}
