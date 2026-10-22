<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserCookieOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->header('Origin');
        // Missing Origin is normal for navigation; CSRF still protects mutations.
        abort_if($origin !== null && $origin !== $request->getSchemeAndHttpHost()
            && ! in_array($origin, config('user-accounts.origins'), true), 403, 'Untrusted website origin.');

        return $next($request);
    }
}
