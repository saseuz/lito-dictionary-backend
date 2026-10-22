<?php

namespace App\Actions\User;

use App\Models\User;
use App\Models\UserVocabulary;

class SaveVocabulary
{
    public function __invoke(User $user, string $word, string $language): UserVocabulary
    {
        $entry = $user->vocabulary()->firstOrCreate(['language' => $language, 'lookup_hash' => hash('sha256', $word)], ['lookup' => $word]);
        abort_unless($entry->lookup === $word, 409, 'Word identity conflict.');

        return $entry;
    }
}
