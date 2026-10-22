<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

class PasskeyCeremonies
{
    public function issue(Request $request, string $purpose, PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options, ?User $user): void
    {
        $request->session()->put('user_passkeys.'.$purpose, [
            'nonce' => (string) Str::uuid(), 'user_id' => $user?->id,
            'version' => $user?->auth_version,
            'expires_at' => now()->getTimestamp() + (int) config('user-accounts.challenge_seconds'),
            'options' => WebAuthn::toJson($options),
        ]);
    }

    public function consume(Request $request, string $purpose, ?User $user): PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions
    {
        $state = $request->session()->pull('user_passkeys.'.$purpose);
        if (! is_array($state) || ! is_string($state['nonce'] ?? null)
            || ($state['user_id'] ?? null) !== $user?->id || ($state['version'] ?? null) !== $user?->auth_version
            || ! is_int($state['expires_at'] ?? null) || $state['expires_at'] <= now()->getTimestamp()
            || ! is_string($state['options'] ?? null)
            || ! Cache::add('user-passkey-used:'.$state['nonce'], true, (int) config('user-accounts.challenge_seconds'))) {
            throw ValidationException::withMessages(['credential' => 'Passkey challenge expired or already used. Start again.']);
        }

        return $purpose === 'store'
            ? WebAuthn::fromJson($state['options'], PublicKeyCredentialCreationOptions::class)
            : WebAuthn::fromJson($state['options'], PublicKeyCredentialRequestOptions::class);
    }
}
