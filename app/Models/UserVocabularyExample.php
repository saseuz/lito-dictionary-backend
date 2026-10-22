<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserVocabularyExample extends Model
{
    protected $fillable = ['text'];

    protected $hidden = ['user_vocabulary_id'];

    /** @return BelongsTo<UserVocabulary, $this> */
    public function vocabulary(): BelongsTo
    {
        return $this->belongsTo(UserVocabulary::class, 'user_vocabulary_id');
    }
}
