<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\UserSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserRecentAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        UserSession::requireRecent($request, $user);

        return $next($request);
    }
}
