<?php

namespace App\Http\Requests\User;

use App\Support\Dictionary\DictionaryText;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WordRequest extends StrictRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('word'))) {
            try {
                $this->merge(['word' => DictionaryText::spelling($this->input('word'))]);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['word' => 'Enter a valid word of 1–255 characters.']);
            }
        }
        if (is_string($this->input('language', 'en'))) {
            $this->merge(['language' => strtolower(trim($this->input('language', 'en')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['word' => ['required', 'string', 'max:255'], 'language' => ['required', 'in:en']];
        if ($this->routeIs('user.history.store')) {
            $rules['client_event_id'] = ['required', 'uuid'];
        }

        return $rules;
    }
}
