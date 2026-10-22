<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Http\Requests\User\StrictRequest;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;

class ProfileUpdateRequest extends StrictRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user('web');
        abort_unless($user instanceof User, 403);

        return $this->profileRules($user->id);
    }
}
