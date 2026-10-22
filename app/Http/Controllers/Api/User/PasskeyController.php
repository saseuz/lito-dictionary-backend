<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Requests\User\PasskeyNameRequest;
use App\Http\Requests\User\PasskeyRequest;
use App\Http\Resources\User\AccountResource;
use App\Models\User;
use App\Support\PasskeyCeremonies;
use App\Support\UserSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

class PasskeyController extends UserController
{
    public function loginOptions(Request $request, GenerateVerificationOptions $generate, PasskeyCeremonies $ceremonies): JsonResponse
    {
        $options = $generate();
        $ceremonies->issue($request, 'login', $options, null);

        return response()->json(['data' => WebAuthn::toBrowserArray($options)]);
    }

    public function confirmOptions(Request $request, GenerateVerificationOptions $generate, PasskeyCeremonies $ceremonies): JsonResponse
    {
        $user = $this->account($request);
        $options = $generate($user);
        $ceremonies->issue($request, 'confirm', $options, $user);

        return response()->json(['data' => WebAuthn::toBrowserArray($options)]);
    }

    public function registrationOptions(Request $request, GenerateRegistrationOptions $generate, PasskeyCeremonies $ceremonies): JsonResponse
    {
        $user = $this->account($request);
        $options = $generate($user);
        $ceremonies->issue($request, 'store', $options, $user);

        return response()->json(['data' => WebAuthn::toBrowserArray($options)]);
    }

    public function login(PasskeyRequest $request, VerifyPasskey $verify): AccountResource
    {
        $passkey = $this->verify($request, $verify);
        $user = $passkey->user;
        abort_unless($user instanceof User, 401);
        UserSession::login($request, $user, $request->boolean('remember'));

        return new AccountResource($user);
    }

    public function confirm(PasskeyRequest $request, VerifyPasskey $verify): Response
    {
        $this->verify($request, $verify, $request->account());
        UserSession::snapshot($request, $request->account(), true);

        return response()->noContent();
    }

    private function verify(PasskeyRequest $request, VerifyPasskey $verify, ?User $user = null): Passkey
    {
        try {
            if (! $request->options instanceof PublicKeyCredentialRequestOptions) {
                throw new \InvalidArgumentException;
            }

            return $verify($request->credential, $request->options, $user);
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => 'The passkey could not be verified.']);
        }
    }

    public function store(PasskeyRequest $request, StorePasskey $store): JsonResponse
    {
        try {
            if (! $request->options instanceof PublicKeyCredentialCreationOptions) {
                throw new \InvalidArgumentException;
            }
            $options = $request->options;
            $passkey = DB::transaction(function () use ($request, $store, $options): Passkey {
                $user = User::query()->lockForUpdate()->findOrFail($request->account()->id);
                UserSession::requireRecent($request, $user);

                return $store($user, $request->string('name')->toString(), $request->credential, $options);
            });
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => 'The passkey could not be registered.']);
        }

        return response()->json(['data' => $this->data($passkey)], 201);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->account($request)->passkeys()->orderByDesc('id')->get()->map(fn (Passkey $key) => $this->data($key))]);
    }

    public function update(PasskeyNameRequest $request, int $userPasskey): JsonResponse
    {
        $key = $request->account()->passkeys()->findOrFail($userPasskey);
        $key->update(['name' => $request->string('name')->toString()]);

        return response()->json(['data' => $this->data($key)]);
    }

    public function destroy(Request $request, int $userPasskey, DeletePasskey $delete): Response
    {
        DB::transaction(function () use ($request, $userPasskey, $delete): void {
            $user = User::query()->lockForUpdate()->findOrFail($this->account($request)->id);
            UserSession::requireRecent($request, $user);
            $key = $user->passkeys()->findOrFail($userPasskey);
            abort_if($user->password === '' && $user->passkeys()->count() <= 1, 409, 'Keep one sign-in method.');
            $delete($user, $key);
        });

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function data(Passkey $key): array
    {
        return ['id' => $key->id, 'name' => $key->name, 'created_at' => $key->created_at, 'last_used_at' => $key->last_used_at];
    }
}
