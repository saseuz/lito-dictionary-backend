<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserVocabularyExample;

class UserVocabularyExamplePolicy
{
    public function update(User $user, UserVocabularyExample $example): bool
    {
        return $example->vocabulary?->user_id === $user->id;
    }

    public function delete(User $user, UserVocabularyExample $example): bool
    {
        return $this->update($user, $example);
    }
}
