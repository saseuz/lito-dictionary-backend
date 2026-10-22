<?php

namespace App\Actions\User;

use App\Models\User;
use App\Models\UserVocabularyExample;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ManageExamples
{
    public function save(User $user, int $vocabulary, ?int $example, string $text): UserVocabularyExample
    {
        return DB::transaction(function () use ($user, $vocabulary, $example, $text): UserVocabularyExample {
            $parent = $user->vocabulary()->lockForUpdate()->findOrFail($vocabulary);
            Gate::forUser($user)->authorize('update', $parent);
            if ($example === null) {
                return $parent->examples()->create(['text' => $text]);
            }
            $entry = $parent->examples()->findOrFail($example);
            Gate::forUser($user)->authorize('update', $entry);
            $entry->update(['text' => $text]);

            return $entry;
        });
    }
}
