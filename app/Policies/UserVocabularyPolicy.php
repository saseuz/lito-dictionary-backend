<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserVocabulary;

class UserVocabularyPolicy
{
    public function view(User $user, UserVocabulary $entry): bool
    {
        return $entry->user_id === $user->id;
    }

    public function update(User $user, UserVocabulary $entry): bool
    {
        return $this->view($user, $entry);
    }

    public function delete(User $user, UserVocabulary $entry): bool
    {
        return $this->view($user, $entry);
    }
}
