<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $searched_at
 * @property CarbonImmutable $expires_at
 */
class SearchHistory extends Model
{
    protected $table = 'search_history';

    public $timestamps = false;

    protected $fillable = ['client_event_id', 'language', 'lookup', 'searched_at', 'expires_at'];

    protected $hidden = ['user_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['searched_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }

    /** @param Builder<SearchHistory> $query */
    public function scopeUnexpired(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
