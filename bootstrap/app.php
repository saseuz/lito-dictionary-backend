<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PrivateUserResponse;
use App\Http\Middleware\PublicDictionaryCors;
use App\Http\Middleware\RequireUser;
use App\Http\Middleware\UseAdminGuard;
use App\Http\Middleware\VerifiedUser;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(UseAdminGuard::class);
        $middleware->append(PrivateUserResponse::class);
        $middleware->replace(HandleCors::class, PublicDictionaryCors::class);
        $middleware->prependToPriorityList(ThrottleRequests::class, RequireUser::class);
        $middleware->appendToPriorityList(RequireUser::class, VerifiedUser::class);
        $middleware->redirectGuestsTo(fn () => route('login'));

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response) {
            if (request()->is('api/v1/me', 'api/v1/me/*', 'api/v1/auth/*')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        });
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'credential', 'token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
