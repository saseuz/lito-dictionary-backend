<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\User\ManageAccount;
use App\Http\Requests\User\AuthRequest;
use App\Http\Resources\User\AccountResource;
use App\Models\User;
use App\Support\UserSession;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends UserController
{
    public function register(AuthRequest $request): JsonResponse
    {
        $user = User::create($request->safe()->only(['name', 'email', 'password']));
        $user->refresh();
        event(new Registered($user));
        UserSession::login($request, $user);

        return (new AccountResource($user))->response()->setStatusCode(201);
    }

    public function login(AuthRequest $request): AccountResource
    {
        if (! Auth::guard('web')->attempt($request->safe()->only(['email', 'password']), $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'The credentials could not be verified.']);
        }
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User, 401);
        $request->session()->forget(['user_auth', 'user_passkeys']);
        $request->session()->regenerate();
        UserSession::snapshot($request, $user, true);

        return new AccountResource($user);
    }

    public function forgot(AuthRequest $request): JsonResponse
    {
        Password::broker('users')->sendResetLink($request->safe()->only(['email']));

        return response()->json(['message' => 'If the account exists, password reset instructions have been sent.']);
    }

    public function reset(AuthRequest $request, ManageAccount $accounts): Response
    {
        $status = Password::broker('users')->reset($request->validated(), function (User $user, string $password) use ($accounts): void {
            $accounts->password($user, $password);
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'The reset request is invalid or expired.']);
        }

        return response()->noContent();
    }

    public function reauthenticate(AuthRequest $request): Response
    {
        $user = $this->account($request);
        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => 'The credentials could not be verified.']);
        }
        UserSession::snapshot($request, $user, true);

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        UserSession::logout($request);

        return response()->noContent();
    }

    public function logoutAll(Request $request, ManageAccount $accounts): Response
    {
        $accounts->logoutAll($this->account($request));

        return $this->logout($request);
    }

    public function resend(Request $request): Response
    {
        $user = $this->account($request);
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->noContent();
    }

    public function verify(Request $request, string $id, string $hash, ManageAccount $accounts): Response
    {
        $user = $this->account($request);
        if ($accounts->verifyEmail($user, $id, $hash)) {
            event(new Verified($user->refresh()));
        }

        return response()->noContent();
    }
}
