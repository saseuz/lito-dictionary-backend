<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

trait InteractsWithUserApi
{
    public function userRequest(string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $response = $this->withCredentials()->json($method, $path, $data, $headers);
        if ($cookie = $response->getCookie(config('session.cookie'))) {
            $this->withCookie(config('session.cookie'), $cookie->getValue());
        }

        return $response;
    }

    public function loginUser(?User $user = null): User
    {
        $user ??= User::factory()->create(['password' => 'test-password-123']);
        $this->userRequest('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'test-password-123'])->assertOk();

        return $user;
    }
}
