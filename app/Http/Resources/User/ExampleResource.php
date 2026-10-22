<?php

namespace App\Http\Resources\User;

use App\Models\UserVocabularyExample;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserVocabularyExample */
class ExampleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'text' => $this->text, 'created_at' => $this->created_at, 'updated_at' => $this->updated_at];
    }
}
