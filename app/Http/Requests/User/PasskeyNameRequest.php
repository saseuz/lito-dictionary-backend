<?php

namespace App\Http\Requests\User;

class PasskeyNameRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255']];
    }
}
