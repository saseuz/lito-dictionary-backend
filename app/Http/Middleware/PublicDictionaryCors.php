<?php

namespace App\Http\Middleware;

use Closure;
use Fruitcake\Cors\CorsService;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicDictionaryCors
{
    public function __construct(private HandleCors $privateCors) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/v1/dictionary/lookup')) {
            return $this->privateCors->handle($request, $next);
        }
        // Public lookup remains usable without cookies from any client origin.
        $cors = new CorsService(['allowed_origins' => ['*'], 'allowed_methods' => ['GET', 'OPTIONS'], 'allowed_headers' => ['*'], 'supports_credentials' => false]);
        if ($cors->isPreflightRequest($request)) {
            return $cors->handlePreflightRequest($request);
        }

        return $cors->addActualRequestHeaders($next($request), $request);
    }
}
