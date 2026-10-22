<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Concerns\InteractsWithUserApi;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\Support\VirtualPasskey;

uses(UsesIsolatedDatabase::class, InteractsWithUserApi::class);

beforeEach(function () {
    config(['session.driver' => 'database', 'session.connection' => 'sqlite']);
    Notification::fake();
    $this->withHeader('Origin', 'http://localhost:3000');
});

function enrollVirtualPasskey(): array
{
    $user = test()->loginUser();
    $device = new VirtualPasskey;
    $options = test()->userRequest('POST', '/api/v1/me/passkeys/options')->assertOk()->json('data');
    $id = test()->userRequest('POST', '/api/v1/me/passkeys', ['name' => 'Test device', 'credential' => $device->register($options)])->assertCreated()->json('data.id');

    return [$user, $device, $id];
}

test('real WebAuthn registration login and confirmation use User not Admin', function () {
    expect(Passkeys::userModel())->toBe(User::class);
    expect(config('passkeys.guard'))->toBe('web');
    expect(config('fortify.guard'))->toBe('admin');
    [$user, $device, $id] = enrollVirtualPasskey();
    $this->userRequest('GET', '/api/v1/me/passkeys')->assertOk()->assertJsonMissingPath('data.0.credential')->assertJsonMissingPath('data.0.credential_id');
    $this->userRequest('POST', '/api/v1/auth/logout')->assertNoContent();
    $options = $this->userRequest('POST', '/api/v1/auth/passkeys/login/options')->assertOk()->json('data');
    $assertion = $device->assert($options);
    $this->userRequest('POST', '/api/v1/auth/passkeys/login', ['credential' => $assertion])->assertOk()->assertJsonPath('data.id', $user->id);
    $this->userRequest('GET', '/api/v1/me')->assertOk();
    expect(Passkey::findOrFail($id)->last_used_at)->not->toBeNull();
    $this->userRequest('POST', '/api/v1/auth/passkeys/login', ['credential' => $assertion])->assertUnprocessable();
    $this->travel(11)->minutes();
    $this->userRequest('DELETE', '/api/v1/me/passkeys/'.$id)->assertForbidden();
    $confirm = $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey/options')->assertOk()->json('data');
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey', ['credential' => $device->assert($confirm, 2)])->assertNoContent();
    $this->userRequest('PATCH', '/api/v1/me/passkeys/'.$id, ['name' => 'Renamed'])->assertOk();
    $this->userRequest('DELETE', '/api/v1/me/passkeys/'.$id)->assertNoContent();
    expect(Passkey::count())->toBe(0);
});

test('passkey verification rejects wrong origins missing user verification and invalid counters', function () {
    [$user, $device] = enrollVirtualPasskey();
    $this->userRequest('POST', '/api/v1/auth/logout')->assertNoContent();
    foreach ([['http://evil.test', true], ['http://localhost:3000', false]] as [$origin, $verified]) {
        $options = $this->userRequest('POST', '/api/v1/auth/passkeys/login/options')->assertOk()->json('data');
        $this->userRequest('POST', '/api/v1/auth/passkeys/login', ['credential' => $device->assert($options, 1, $origin, $verified)])->assertUnprocessable();
    }
    $options = $this->userRequest('POST', '/api/v1/auth/passkeys/login/options')->assertOk()->json('data');
    $this->userRequest('POST', '/api/v1/auth/passkeys/login', ['credential' => $device->assert($options, 1)])->assertOk();
    $options = $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey/options')->assertOk()->json('data');
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey', ['credential' => $device->assert($options, 1)])->assertUnprocessable();
});

test('challenges expire are consumed on malformed input and cannot cross purposes or owners', function () {
    [$user, $device, $id] = enrollVirtualPasskey();
    $options = $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey/options')->assertOk()->json('data');
    $this->userRequest('POST', '/api/v1/auth/passkeys/login', ['credential' => $device->assert($options)])->assertUnprocessable();
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey', ['credential' => []])->assertUnprocessable();
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey', ['credential' => $device->assert($options)])->assertUnprocessable();
    $options = $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey/options')->assertOk()->json('data');
    $this->travel(5)->minutes();
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey', ['credential' => $device->assert($options)])->assertUnprocessable();
    $other = $this->loginUser();
    $this->userRequest('DELETE', '/api/v1/me/passkeys/'.$id)->assertNotFound();
    $options = $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey/options')->assertOk()->json('data');
    $this->userRequest('POST', '/api/v1/auth/reauthenticate/passkey', ['credential' => $device->assert($options)])->assertUnprocessable();
});

test('cryptographically invalid assertions and incorrect RP challenges are rejected', function () {
    [$user, $device] = enrollVirtualPasskey();
    $this->userRequest('POST', '/api/v1/auth/logout')->assertNoContent();
    foreach (['signature', 'challenge', 'rp'] as $fault) {
        $options = $this->userRequest('POST', '/api/v1/auth/passkeys/login/options')->assertOk()->json('data');
        if ($fault === 'challenge') {
            $options['challenge'] = Base64UrlSafe::encodeUnpadded(random_bytes(32));
        }
        if ($fault === 'rp') {
            $options['rpId'] = 'wrong.example';
        }
        $credential = $device->assert($options, 1);
        if ($fault === 'signature') {
            $credential['response']['signature'] = Base64UrlSafe::encodeUnpadded(random_bytes(256));
        }
        $this->userRequest('POST', '/api/v1/auth/passkeys/login', ['credential' => $credential])->assertUnprocessable();
        $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
    }
});
