<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class UserAccountServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Fortify configures this package during registration, even with its features off.
        // User-only settings are fixed at boot, never switched per request.
        Passkeys::useUserModel(User::class);
        config(['passkeys.guard' => 'web', 'passkeys.relying_party_id' => config('user-accounts.passkey_rp_id'), 'passkeys.allowed_origins' => config('user-accounts.origins')]);
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $valid): bool => $valid && $token->expires_at !== null && $token->expires_at->isFuture());
        VerifyEmail::createUrlUsing(fn (User $user): string => rtrim(config('user-accounts.frontend_url'), '/').'/verify-email?'.http_build_query([
            'verification' => URL::temporarySignedRoute('user.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]),
        ]));
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim(config('user-accounts.frontend_url'), '/').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));
        RateLimiter::for('user-login', fn (Request $request): array => [
            Limit::perMinute(5)->by('identity:'.hash('sha256', strtolower((string) $request->input('email')).'|'.$request->ip())),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('user-recovery', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('user-passkeys', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('user-private', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->user()?->getAuthIdentifier()));
    }
}
