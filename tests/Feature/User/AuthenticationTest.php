<?php

use App\Actions\User\ManageAccount;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InteractsWithUserApi;
use Tests\Concerns\UsesIsolatedDatabase;

uses(UsesIsolatedDatabase::class, InteractsWithUserApi::class);

beforeEach(function () {
    config(['session.driver' => 'database', 'session.connection' => 'sqlite']);
    Notification::fake();
    $this->withHeader('Origin', 'http://localhost:3000');
});

test('password registration creates an unverified integer User and a regenerated database session', function () {
    $guest = $this->userRequest('GET', '/sanctum/csrf-cookie')->assertNoContent();
    $old = $guest->getCookie(config('session.cookie'))->getValue();
    $response = $this->userRequest('POST', '/api/v1/auth/register', ['name' => 'Reader', 'email' => 'reader@example.test', 'password' => 'test-password-123', 'password_confirmation' => 'test-password-123'])
        ->assertCreated()->assertJsonPath('data.email_verified_at', null)->assertJsonMissingPath('data.password');
    $user = User::firstOrFail();
    expect($user->id)->toBeInt();
    expect(Hash::check('test-password-123', $user->password))->toBeTrue();
    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
        $url = $notification->toMail($user)->actionUrl;
        expect($url)->toStartWith('http://localhost:3000/verify-email?');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $request = Request::create($query['verification']);
        expect(URL::hasValidSignature($request))->toBeTrue();
        expect($request->path())->toBe('api/v1/auth/email/verify/'.$user->id.'/'.sha1($user->email));

        return true;
    });
    $session = $response->getCookie(config('session.cookie'))->getValue();
    expect($session)->not->toBe($old);
    $this->assertDatabaseMissing('sessions', ['id' => $old]);
    $this->assertDatabaseHas('sessions', ['id' => $session, 'user_id' => (string) $user->id]);
    $this->userRequest('GET', '/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
    $this->userRequest('GET', '/api/v1/me/vocabulary')->assertForbidden();
    $this->userRequest('GET', '/admin/dashboard')->assertUnauthorized();
});

test('guest personal routes are JSON 401 without private cacheability', function () {
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
    $this->userRequest('GET', '/api/v1/me/vocabulary')->assertUnauthorized();
});

test('Admin credentials and Admin sessions cannot access User resources', function () {
    $admin = Admin::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'test-password-123']);
    $this->userRequest('POST', '/api/v1/auth/login', ['email' => $admin->email, 'password' => 'test-password-123'])->assertUnprocessable();
    $this->userRequest('POST', '/admin/login', ['email' => $admin->email, 'password' => 'test-password-123'])->assertSuccessful();
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
    $this->userRequest('GET', '/api/v1/me/vocabulary')->assertUnauthorized();
    expect(config('auth.defaults.guard'))->toBe('web');
    expect(config('fortify.guard'))->toBe('admin');
});

test('failed login is throttled separately from Admin', function () {
    $user = User::factory()->create();
    for ($i = 0; $i < 5; $i++) {
        $this->userRequest('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    }
    $this->userRequest('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertTooManyRequests();
});

test('logout invalidates the real persisted session', function () {
    $this->loginUser();
    $response = $this->userRequest('GET', '/api/v1/me')->assertOk();
    $old = $response->getCookie(config('session.cookie'))->getValue();
    $this->userRequest('POST', '/api/v1/auth/logout')->assertNoContent();
    $this->assertDatabaseMissing('sessions', ['id' => $old]);
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
});

test('version revocation rejects older sessions even without password changes', function () {
    $user = $this->loginUser();
    $user->increment('auth_version');
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
    $this->userRequest('GET', '/settings/profile')->assertUnauthorized();
});

test('signed verification is bound to the User and email and expires', function () {
    $user = $this->loginUser(User::factory()->unverified()->create(['password' => 'test-password-123']));
    $url = URL::temporarySignedRoute('user.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);
    $this->userRequest('GET', $url.'&tampered=1')->assertForbidden();
    $this->userRequest('GET', URL::temporarySignedRoute('user.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
    $this->userRequest('GET', URL::temporarySignedRoute('user.verify', now()->addMinute(), ['id' => $user->id + 1, 'hash' => sha1($user->email)]))->assertForbidden();
    $this->userRequest('GET', $url)->assertNoContent();
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->userRequest('GET', '/api/v1/me/vocabulary')->assertOk();
});

test('password recovery is generic and reset revokes tokens and old sessions', function () {
    $user = $this->loginUser();
    $user->createToken('fixture', ['profile:read'], now()->addDay());
    $missing = $this->userRequest('POST', '/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])->assertOk()->json();
    $existing = $this->userRequest('POST', '/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->json();
    expect($existing)->toBe($missing);
    Notification::assertSentTo($user, ResetPassword::class, fn ($notification) => str_starts_with($notification->toMail($user)->actionUrl, 'http://localhost:3000/reset-password?'));
    $token = Password::broker('users')->createToken($user);
    $payload = ['email' => $user->email, 'token' => $token, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];
    $this->userRequest('POST', '/api/v1/auth/reset-password', $payload)->assertNoContent();
    expect($user->tokens()->count())->toBe(0);
    expect($user->fresh()->auth_version)->toBe(2);
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
    $this->userRequest('POST', '/api/v1/auth/reset-password', $payload)->assertUnprocessable();
});

test('recent authentication is User scoped and email changes revoke credentials', function () {
    $user = $this->loginUser();
    $user->createToken('fixture', ['profile:read'], now()->addDay());
    $this->travel(11)->minutes();
    $this->userRequest('PATCH', '/api/v1/me', ['email' => 'changed@example.test'])->assertForbidden();
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/password', ['password' => 'wrong'])->assertUnprocessable();
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/password', ['password' => 'test-password-123'])->assertNoContent();
    $this->userRequest('PATCH', '/api/v1/me', ['email' => 'changed@example.test'])->assertOk()->assertJsonPath('data.email_verified_at', null);
    expect($user->tokens()->count())->toBe(0);
    $this->userRequest('GET', '/api/v1/me')->assertOk();
    $this->userRequest('GET', '/api/v1/me/history')->assertForbidden();
});

test('User write requests reject ownership and authentication fields', function () {
    $user = $this->loginUser();
    $this->userRequest('PATCH', '/api/v1/me', ['name' => 'Changed', 'auth_version' => 900, 'email_verified_at' => now()->toIso8601String()])->assertUnprocessable();
    expect($user->fresh()->name)->toBe($user->name);
    $this->userRequest('POST', '/api/v1/auth/register', ['name' => 'Bad', 'email' => 'new@example.test', 'password' => 'test-password-123', 'password_confirmation' => 'test-password-123', 'roles' => ['super-admin']])->assertUnprocessable();
});

test('CSRF is required for cookie mutations and accepted with the issued XSRF cookie', function () {
    $csrf = new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    };
    app()->instance(PreventRequestForgery::class, $csrf);
    app()->instance(ValidateCsrfToken::class, $csrf);
    $user = User::factory()->create(['password' => 'test-password-123']);
    $bootstrap = $this->userRequest('GET', '/sanctum/csrf-cookie')->assertNoContent();
    $this->userRequest('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'test-password-123'])->assertStatus(419);
    $encryptedXsrf = $bootstrap->getCookie('XSRF-TOKEN', false)->getValue();
    $this->userRequest('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'test-password-123'], ['X-XSRF-TOKEN' => $encryptedXsrf])->assertOk();
    $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'bird'])->assertStatus(419);
});

test('Admin password confirmation cannot authorize User credential changes', function () {
    $user = $this->loginUser();
    $this->travel(11)->minutes();
    $admin = Admin::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'staff-password-123']);
    $this->userRequest('POST', '/admin/login', ['email' => $admin->email, 'password' => 'staff-password-123'])->assertSuccessful();
    $this->userRequest('POST', '/admin/user/confirm-password', ['password' => 'staff-password-123'])->assertSuccessful();
    $this->userRequest('POST', '/api/v1/me/tokens', ['name' => 'Denied', 'abilities' => ['profile:read']])->assertForbidden();
});

test('logout all revokes tokens and old database sessions', function () {
    $user = $this->loginUser();
    $user->createToken('extension', ['profile:read'], now()->addDay());
    $this->userRequest('POST', '/api/v1/auth/logout-all')->assertNoContent();
    expect($user->tokens()->count())->toBe(0);
    expect($user->fresh()->auth_version)->toBe(2);
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
});

test('password change invalidates the current cookie and bearer tokens', function () {
    $user = $this->loginUser();
    $user->createToken('extension', ['profile:read'], now()->addDay());
    $this->userRequest('PUT', '/api/v1/me/password', ['password' => 'replacement-password', 'password_confirmation' => 'replacement-password'])->assertNoContent();
    expect(Hash::check('replacement-password', $user->fresh()->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
});

test('account deletion rolls back token cleanup if deletion fails', function () {
    $user = $this->loginUser();
    $user->createToken('extension', ['profile:read'], now()->addDay());
    User::deleting(function () {
        throw new RuntimeException('Synthetic deletion failure');
    });
    try {
        app(ManageAccount::class)->delete($user);
        $this->fail('Deletion should fail');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Synthetic deletion failure');
    }
    expect($user->fresh())->not->toBeNull();
    expect($user->tokens()->count())->toBe(1);
});

test('private CORS is credentialed and explicit while public lookup remains anonymous and stateless', function () {
    $this->userRequest('OPTIONS', '/api/v1/me', [], ['Origin' => 'http://localhost:3000', 'Access-Control-Request-Method' => 'GET'])
        ->assertSuccessful()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')->assertHeader('Access-Control-Allow-Credentials', 'true');
    $this->userRequest('OPTIONS', '/api/v1/me', [], ['Origin' => 'http://evil.test', 'Access-Control-Request-Method' => 'GET'])->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    $this->userRequest('POST', '/api/v1/auth/login', ['email' => 'none@example.test', 'password' => 'wrong'], ['Origin' => 'http://evil.test'])->assertForbidden();
    $this->userRequest('GET', '/api/v1/dictionary/lookup?word=', [], ['Origin' => 'http://any-client.test'])
        ->assertUnprocessable()->assertHeader('Access-Control-Allow-Origin', '*')->assertHeaderMissing('Access-Control-Allow-Credentials')->assertCookieMissing(config('session.cookie'));
    $this->assertDatabaseCount('search_history', 0);
});

test('remembered User login creates a versioned session without granting recent authentication', function () {
    $user = User::factory()->create(['password' => 'test-password-123']);
    $response = $this->userRequest('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'test-password-123', 'remember' => true])->assertOk();
    $recallerName = Auth::guard('web')->getRecallerName();
    $remembered = $response->getCookie($recallerName)->getValue();
    $this->withCookie($recallerName, $remembered)->withCookie(config('session.cookie'), '');
    $this->userRequest('GET', '/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
    $this->userRequest('POST', '/api/v1/me/tokens', ['name' => 'Denied until confirmed', 'abilities' => ['profile:read']])->assertForbidden();
    app(ManageAccount::class)->logoutAll($user->fresh());
    $this->withCookie(config('session.cookie'), '');
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
});

test('an in-flight old-email verification cannot verify a changed address', function () {
    $stale = User::factory()->unverified()->create();
    $current = $stale->fresh();
    $current->forceFill(['email' => 'new-address@example.test', 'auth_version' => 2])->save();
    try {
        app(ManageAccount::class)->verifyEmail($stale, (string) $stale->id, sha1($stale->email));
        $this->fail('The stale verification must fail');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(403);
    }
    expect($current->fresh()->email_verified_at)->toBeNull();
});
