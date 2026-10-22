<?php

namespace App\Http\Requests\User;

class ListRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['cursor' => ['sometimes', 'string', 'max:2048'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']];
    }
}
