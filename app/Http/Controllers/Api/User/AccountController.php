<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\User\ManageAccount;
use App\Http\Requests\User\AuthRequest;
use App\Http\Requests\User\ProfileRequest;
use App\Http\Resources\User\AccountResource;
use App\Support\UserSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AccountController extends UserController
{
    public function show(Request $request): AccountResource
    {
        return new AccountResource($this->account($request));
    }

    public function update(ProfileRequest $request, ManageAccount $accounts): AccountResource
    {
        /** @var array{name?: string, email?: string} $data */
        $data = $request->validated();

        return new AccountResource($accounts->profile($request, $request->account(), $data));
    }

    public function password(AuthRequest $request, ManageAccount $accounts): Response
    {
        $accounts->password($request->account(), $request->string('password')->toString());
        UserSession::logout($request);

        return response()->noContent();
    }

    public function destroy(Request $request, ManageAccount $accounts): Response
    {
        $accounts->delete($this->account($request));
        UserSession::logout($request);

        return response()->noContent();
    }
}
