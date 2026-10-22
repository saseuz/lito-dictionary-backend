<?php

namespace App\Http\Requests\User;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $email = ['required', 'string', 'email', 'max:255'];
        $password = ['required', 'string', 'max:1024'];

        return match ($this->route()?->getActionMethod()) {
            'register' => ['name' => ['required', 'string', 'max:255'], 'email' => [...$email, Rule::unique('users')], 'password' => [...$password, Password::min(12), 'confirmed'], 'password_confirmation' => ['required', 'string']],
            'login' => ['email' => $email, 'password' => $password, 'remember' => ['sometimes', 'boolean']],
            'forgot' => ['email' => $email],
            'reset' => ['email' => $email, 'token' => ['required', 'string', 'max:255'], 'password' => [...$password, Password::min(12), 'confirmed'], 'password_confirmation' => ['required', 'string']],
            'password' => ['password' => [...$password, Password::min(12), 'confirmed'], 'password_confirmation' => ['required', 'string']],
            'reauthenticate' => ['password' => $password],
            default => [],
        };
    }
}
