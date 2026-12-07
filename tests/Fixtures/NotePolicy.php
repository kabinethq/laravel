<?php

namespace Kabinet\Laravel\Tests\Fixtures;

/** No `scope`: the panel can't tell which notes a user may list, so it must refuse to. */
final class NotePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Note $note): bool
    {
        return true;
    }
}
