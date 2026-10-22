<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\UserSession;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class RequireUser
{
    public function handle(Request $request, Closure $next, string $mode = 'any', ?string $ability = null): Response
    {
        $user = Auth::guard($mode === 'cookie' ? 'web' : 'sanctum')->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        $token = $user->currentAccessToken();
        if ($mode === 'cookie') {
            abort_if($request->bearerToken() !== null, 403, 'Website session required.');
        }
        if (! $token instanceof PersonalAccessToken || $mode === 'cookie') {
            if (Auth::guard('web')->viaRemember()) {
                UserSession::snapshot($request, $user);
            }
            if (! $request->hasSession() || $request->session()->get('user_auth.id') !== $user->id
                || $request->session()->get('user_auth.version') !== $user->auth_version) {
                if ($request->hasSession()) {
                    UserSession::logout($request);
                }
                throw new AuthenticationException;
            }
        } elseif ($ability !== null) {
            abort_unless($user->hasVerifiedEmail() && $token->can($ability), 403);
        }
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
