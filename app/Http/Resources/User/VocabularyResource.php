<?php

namespace App\Http\Resources\User;

use App\Models\UserVocabulary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserVocabulary */
class VocabularyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'word' => $this->lookup, 'language' => $this->language, 'created_at' => $this->created_at];
    }
}
