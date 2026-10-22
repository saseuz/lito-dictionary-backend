<?php

namespace App\Http\Requests\User;

class ExampleRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['text' => ['required', 'string', 'max:2000']];
    }
}
