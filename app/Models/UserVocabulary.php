<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserVocabulary extends Model
{
    protected $table = 'user_vocabulary';

    protected $fillable = ['language', 'lookup', 'lookup_hash'];

    protected $hidden = ['user_id', 'lookup_hash'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<UserVocabularyExample, $this> */
    public function examples(): HasMany
    {
        return $this->hasMany(UserVocabularyExample::class);
    }
}
