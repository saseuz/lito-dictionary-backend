<?php

namespace App\Actions\User;

use App\Models\User;
use App\Notifications\AccountEmailChanged;
use App\Support\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class ManageAccount
{
    public function verifyEmail(User $user, string $id, string $hash): bool
    {
        return DB::transaction(function () use ($user, $id, $hash): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->auth_version === $user->auth_version
                && (string) $locked->id === $id
                && hash_equals(sha1($locked->getEmailForVerification()), $hash), 403);

            // An email change and verification must serialize on the same User row.
            return ! $locked->hasVerifiedEmail() && $locked->markEmailAsVerified();
        });
    }

    private function revoke(User $user): void
    {
        $user->forceFill(['auth_version' => $user->auth_version + 1, 'remember_token' => Str::random(60)])->save();
        $user->tokens()->delete();
    }

    /** @param array{name?: string, email?: string} $data */
    public function profile(Request $request, User $user, array $data): User
    {
        $oldEmail = $user->email;
        $updated = DB::transaction(function () use ($request, $user, $data): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->auth_version === $user->auth_version, 401);
            $locked->fill($data);
            if ($locked->isDirty('email')) {
                UserSession::requireRecent($request, $locked);
                DB::table('password_reset_tokens')->where('email', $locked->getOriginal('email'))->delete();
                $locked->email_verified_at = null;
                $this->revoke($locked);
            }
            $locked->save();

            return $locked;
        });
        if ($updated->email !== $oldEmail) {
            UserSession::snapshot($request, $updated, true);
            Notification::route('mail', $oldEmail)->notify(new AccountEmailChanged);
            $updated->sendEmailVerificationNotification();
        }

        return $updated;
    }

    public function password(User $user, string $password): User
    {
        return DB::transaction(function () use ($user, $password): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->auth_version === $user->auth_version, 401);
            $locked->password = $password;
            $this->revoke($locked);
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();

            return $locked;
        });
    }

    public function logoutAll(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->auth_version === $user->auth_version, 401);
            $this->revoke($locked);
        });
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->auth_version === $user->auth_version, 401);
            $locked->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            $locked->delete();
        });
    }
}
