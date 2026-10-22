<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Requests\User\TokenRequest;
use App\Models\User;
use App\Support\UserSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class TokenController extends UserController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->account($request)->tokens()->orderByDesc('id')->get(['id', 'name', 'abilities', 'created_at', 'last_used_at', 'expires_at'])]);
    }

    public function store(TokenRequest $request): JsonResponse
    {
        $token = DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->account()->id);
            UserSession::requireRecent($request, $user);
            abort_unless($user->hasVerifiedEmail(), 403);
            abort_if($user->tokens()->where('expires_at', '>', now())->count() >= (int) config('user-accounts.max_tokens'), 422, 'Revoke an existing token first.');
            /** @var list<string> $abilities */
            $abilities = $request->validated('abilities');

            return $user->createToken($request->string('name')->toString(), $abilities, now()->addDays((int) config('user-accounts.token_days')));
        });

        return response()->json(['data' => ['id' => $token->accessToken->id, 'token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at]], 201);
    }

    public function destroy(Request $request, int $token): Response
    {
        $this->account($request)->tokens()->findOrFail($token)->delete();

        return response()->noContent();
    }

    public function revokeCurrent(Request $request): Response
    {
        $token = $this->account($request)->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403, 'Bearer token required.');
        $token->delete();

        return response()->noContent();
    }
}
