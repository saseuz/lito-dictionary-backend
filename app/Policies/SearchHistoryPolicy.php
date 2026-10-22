<?php

namespace App\Policies;

use App\Models\SearchHistory;
use App\Models\User;

class SearchHistoryPolicy
{
    public function delete(User $user, SearchHistory $entry): bool
    {
        return $entry->user_id === $user->id;
    }
}
