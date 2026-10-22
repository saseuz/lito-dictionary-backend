<?php

namespace App\Actions\User;

use App\Models\SearchHistory;
use App\Models\User;

class RecordSearch
{
    public function __invoke(User $user, string $word, string $language, string $event): SearchHistory
    {
        $entry = $user->searchHistory()->firstOrCreate(['client_event_id' => strtolower($event)], [
            'lookup' => $word, 'language' => $language, 'searched_at' => now(), 'expires_at' => now()->addDays(30),
        ]);
        abort_unless($entry->lookup === $word && $entry->language === $language, 409, 'Event identity conflict.');
        abort_unless($entry->expires_at->isFuture(), 409, 'Event expired.');

        return $entry;
    }
}
