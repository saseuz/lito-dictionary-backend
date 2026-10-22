<?php

use App\Http\Controllers\Api\User\AccountController;
use App\Http\Controllers\Api\User\AuthController;
use App\Http\Controllers\Api\User\ExampleController;
use App\Http\Controllers\Api\User\HistoryController;
use App\Http\Controllers\Api\User\PasskeyController;
use App\Http\Controllers\Api\User\TokenController;
use App\Http\Controllers\Api\User\VocabularyController;
use App\Http\Middleware\RequireUser;
use App\Http\Middleware\UserCookieOrigin;
use App\Http\Middleware\UserRecentAuthentication;
use App\Http\Middleware\VerifiedUser;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Cookie-only authentication bootstrap. This group is loaded from api.php, not web.php.
Route::prefix('v1')->name('user.')->middleware(['web', UserCookieOrigin::class])->group(function () {
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:user-recovery')->name('register');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:user-login')->name('login');
    Route::post('auth/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:user-recovery')->name('forgot');
    Route::post('auth/reset-password', [AuthController::class, 'reset'])->middleware('throttle:user-recovery')->name('reset');
    Route::post('auth/passkeys/login/options', [PasskeyController::class, 'loginOptions'])->middleware('throttle:user-passkeys')->name('passkeys.login.options');
    Route::post('auth/passkeys/login', [PasskeyController::class, 'login'])->middleware('throttle:user-passkeys')->name('passkeys.login');

    Route::middleware(RequireUser::class.':cookie')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->middleware(UserRecentAuthentication::class)->name('logout-all');
        Route::post('auth/reauthenticate/password', [AuthController::class, 'reauthenticate'])->middleware('throttle:user-login')->name('reauthenticate');
        Route::post('auth/reauthenticate/passkey/options', [PasskeyController::class, 'confirmOptions'])->middleware('throttle:user-passkeys')->name('passkeys.confirm.options');
        Route::post('auth/reauthenticate/passkey', [PasskeyController::class, 'confirm'])->middleware('throttle:user-passkeys')->name('passkeys.confirm');
        Route::post('auth/email/verification-notification', [AuthController::class, 'resend'])->middleware('throttle:user-recovery')->name('verification.send');
        Route::get('auth/email/verify/{id}/{hash}', [AuthController::class, 'verify'])->middleware(['signed', 'throttle:user-recovery'])->name('verify');
        Route::patch('me', [AccountController::class, 'update'])->name('profile.update');
        Route::put('me/password', [AccountController::class, 'password'])->middleware(UserRecentAuthentication::class)->name('password');
        Route::delete('me', [AccountController::class, 'destroy'])->middleware(UserRecentAuthentication::class)->name('destroy');
        Route::middleware([VerifiedUser::class, 'throttle:user-private'])->group(function () {
            Route::get('me/passkeys', [PasskeyController::class, 'index'])->name('passkeys.index');
            Route::get('me/tokens', [TokenController::class, 'index'])->name('tokens.index');
            Route::delete('me/tokens/{token}', [TokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');
            Route::middleware(UserRecentAuthentication::class)->group(function () {
                Route::post('me/passkeys/options', [PasskeyController::class, 'registrationOptions'])->name('passkeys.options');
                Route::post('me/passkeys', [PasskeyController::class, 'store'])->name('passkeys.store');
                Route::patch('me/passkeys/{userPasskey}', [PasskeyController::class, 'update'])->whereNumber('userPasskey')->name('passkeys.update');
                Route::delete('me/passkeys/{userPasskey}', [PasskeyController::class, 'destroy'])->whereNumber('userPasskey')->name('passkeys.destroy');
                Route::post('me/tokens', [TokenController::class, 'store'])->name('tokens.store');
            });
        });
    });
});

// Only private resource routes get Sanctum's stateful middleware. Public lookup stays stateless.
Route::prefix('v1')->name('user.')->middleware(EnsureFrontendRequestsAreStateful::class)->group(function () {
    Route::get('me', [AccountController::class, 'show'])->middleware(RequireUser::class.':any,profile:read')->name('show');
    Route::delete('auth/token', [TokenController::class, 'revokeCurrent'])->middleware(RequireUser::class)->name('token.revoke');
    Route::prefix('me')->group(function () {
        foreach ([
            ['GET', 'vocabulary', VocabularyController::class, 'index', 'vocabulary:read', 'vocabulary.index'],
            ['GET', 'vocabulary/{vocabulary}', VocabularyController::class, 'show', 'vocabulary:read', 'vocabulary.show'],
            ['POST', 'vocabulary', VocabularyController::class, 'store', 'vocabulary:write', 'vocabulary.store'],
            ['DELETE', 'vocabulary/{vocabulary}', VocabularyController::class, 'destroy', 'vocabulary:write', 'vocabulary.destroy'],
            ['GET', 'vocabulary/{vocabulary}/examples', ExampleController::class, 'index', 'examples:read', 'examples.index'],
            ['POST', 'vocabulary/{vocabulary}/examples', ExampleController::class, 'store', 'examples:write', 'examples.store'],
            ['PATCH', 'vocabulary/{vocabulary}/examples/{example}', ExampleController::class, 'update', 'examples:write', 'examples.update'],
            ['DELETE', 'vocabulary/{vocabulary}/examples/{example}', ExampleController::class, 'destroy', 'examples:write', 'examples.destroy'],
            ['GET', 'history', HistoryController::class, 'index', 'history:read', 'history.index'],
            ['POST', 'history', HistoryController::class, 'store', 'history:write', 'history.store'],
            ['DELETE', 'history', HistoryController::class, 'clear', 'history:write', 'history.clear'],
            ['DELETE', 'history/{history}', HistoryController::class, 'destroy', 'history:write', 'history.destroy'],
        ] as [$method, $path, $controller, $action, $ability, $name]) {
            Route::match([$method], $path, [$controller, $action])->middleware([RequireUser::class.':any,'.$ability, VerifiedUser::class, 'throttle:user-private'])->whereNumber(['vocabulary', 'example', 'history'])->name($name);
        }
    });
});
