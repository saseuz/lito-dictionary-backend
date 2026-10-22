<?php

namespace App\Http\Requests\User;

use App\Support\PasskeyCeremonies;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Support\WebAuthn;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

class PasskeyRequest extends StrictRequest
{
    public PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options;

    public PublicKeyCredential $credential;

    protected function prepareForValidation(): void
    {
        $purpose = $this->route()?->getActionMethod() ?? '';
        // Consume before payload validation so malformed submissions cannot reuse a challenge.
        $this->options = app(PasskeyCeremonies::class)->consume($this, $purpose, $purpose === 'login' ? null : $this->account());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['credential' => ['required', 'array', 'max:10']];
        if ($this->route()?->getActionMethod() === 'store') {
            $rules['name'] = ['required', 'string', 'max:255'];
        }
        if ($this->route()?->getActionMethod() === 'login') {
            $rules['remember'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    protected function passedValidation(): void
    {
        try {
            $json = json_encode($this->input('credential'), JSON_THROW_ON_ERROR);
            if (strlen($json) > 32768) {
                throw new \InvalidArgumentException;
            }
            $this->credential = WebAuthn::fromJson($json, PublicKeyCredential::class);
            if (strlen(Base64UrlSafe::encodeUnpadded($this->credential->rawId)) > 255) {
                throw new \InvalidArgumentException;
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => 'Invalid passkey response.']);
        }
    }
}
