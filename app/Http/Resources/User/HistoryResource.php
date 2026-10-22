<?php

namespace App\Http\Resources\User;

use App\Models\SearchHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SearchHistory */
class HistoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'word' => $this->lookup, 'language' => $this->language, 'client_event_id' => $this->client_event_id, 'searched_at' => $this->searched_at, 'expires_at' => $this->expires_at];
    }
}
