<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithUserApi;
use Tests\Concerns\UsesIsolatedDatabase;

uses(UsesIsolatedDatabase::class, InteractsWithUserApi::class);

beforeEach(function () {
    config(['session.driver' => 'database', 'session.connection' => 'sqlite']);
    Notification::fake();
});

test('website issues only allowed expiring abilities and returns secrets once', function () {
    $this->withHeader('Origin', 'http://localhost:3000');
    $user = $this->loginUser();
    $this->userRequest('POST', '/api/v1/me/tokens', ['name' => 'Extension', 'abilities' => ['*']])->assertUnprocessable();
    $issued = $this->userRequest('POST', '/api/v1/me/tokens', ['name' => 'Extension', 'abilities' => ['vocabulary:read']])->assertCreated()->json('data');
    $stored = $user->tokens()->firstOrFail();
    expect($stored->token)->not->toBe($issued['token']);
    expect($stored->expires_at)->not->toBeNull();
    $this->userRequest('GET', '/api/v1/me/tokens')->assertOk()->assertJsonMissingPath('data.0.token');
    $this->userRequest('DELETE', '/api/v1/me/tokens/'.$stored->id)->assertNoContent();
    expect($user->tokens()->count())->toBe(0);
});

test('bearer access enforces abilities verification ownership expiry and cookie-only boundaries', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $foreign = $other->vocabulary()->create(['language' => 'en', 'lookup' => 'bird', 'lookup_hash' => hash('sha256', 'bird')]);
    $token = $user->createToken('Extension', ['profile:read', 'vocabulary:read'], now()->addDay())->plainTextToken;
    $this->withToken($token);
    $this->userRequest('GET', '/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
    $this->userRequest('GET', '/api/v1/me/vocabulary')->assertOk();
    $this->userRequest('GET', '/api/v1/me/vocabulary/'.$foreign->id)->assertNotFound();
    $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'bird'])->assertForbidden();
    $this->userRequest('GET', '/api/v1/me/history')->assertForbidden();
    $this->userRequest('POST', '/api/v1/me/tokens', ['name' => 'Bad', 'abilities' => ['profile:read']])->assertUnauthorized();
    $this->userRequest('POST', '/api/v1/me/passkeys/options')->assertUnauthorized();
    $user->forceFill(['email_verified_at' => null])->save();
    $this->userRequest('GET', '/api/v1/me')->assertForbidden();
    $this->userRequest('DELETE', '/api/v1/auth/token')->assertNoContent();
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
    $this->withToken($user->createToken('Expired', ['profile:read'], now()->subSecond())->plainTextToken);
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
    $this->withToken($user->createToken('No expiry', ['profile:read'])->plainTextToken);
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
});
