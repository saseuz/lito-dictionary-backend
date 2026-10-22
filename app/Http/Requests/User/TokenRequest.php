<?php

namespace App\Http\Requests\User;

use Illuminate\Validation\Rule;

class TokenRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100'], 'abilities' => ['required', 'array', 'min:1', 'max:7'], 'abilities.*' => ['required', 'string', 'distinct', Rule::in(config('user-accounts.token_abilities'))]];
    }
}
