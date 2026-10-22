<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserSession
{
    public static function login(Request $request, User $user, bool $remember = false): void
    {
        $request->session()->forget(['user_auth', 'user_passkeys']);
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        self::snapshot($request, $user, true);
    }

    public static function snapshot(Request $request, User $user, bool $confirmed = false): void
    {
        $request->session()->put('user_auth', [
            'id' => $user->id, 'version' => $user->auth_version,
            'confirmed_at' => $confirmed ? now()->getTimestamp() : 0,
        ]);
    }

    public static function requireRecent(Request $request, User $user): void
    {
        abort_unless($request->hasSession()
            && $request->session()->get('user_auth.id') === $user->id
            && $request->session()->get('user_auth.version') === $user->auth_version
            && (int) $request->session()->get('user_auth.confirmed_at', 0) > now()->getTimestamp() - (int) config('user-accounts.reauth_seconds'),
            403, 'Recent User authentication required.');
    }

    public static function logout(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
