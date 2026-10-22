<?php

namespace App\Http\Requests\User;

use Illuminate\Validation\Rule;

class ProfileRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['sometimes', 'required', 'string', 'max:255'], 'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($this->account()->id)]];
    }
}
