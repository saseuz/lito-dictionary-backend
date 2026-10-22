<?php

use App\Models\DictionaryResult;
use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithUserApi;
use Tests\Concerns\UsesIsolatedDatabase;

uses(UsesIsolatedDatabase::class, InteractsWithUserApi::class);

beforeEach(function () {
    config(['session.driver' => 'database', 'session.connection' => 'sqlite']);
    Notification::fake();
    Http::preventStrayRequests();
    $this->withHeader('Origin', 'http://localhost:3000');
});

test('saving is a normalized idempotent bookmark and never persists or fetches provider content', function () {
    $this->loginUser();
    $first = $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => "  cafe\u{0301}  "])->assertCreated()->assertJsonPath('data.word', 'café')->json('data.id');
    $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'café'])->assertOk()->assertJsonPath('data.id', $first);
    $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'CAFÉ'])->assertCreated();
    $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'unknown-to-provider'])->assertCreated();
    $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'bad', 'definitions' => ['unlicensed']])->assertUnprocessable();
    $this->userRequest('GET', '/api/v1/me/vocabulary')->assertOk()->assertJsonCount(3, 'data')->assertJsonMissingPath('data.0.lookup_hash')->assertHeader('Cache-Control', 'no-store, private');
    expect(DictionaryResult::count())->toBe(0);
    Http::assertNothingSent();
});

test('vocabulary and nested examples are private and cascade independently of history', function () {
    $user = $this->loginUser();
    $other = User::factory()->create();
    $foreign = $other->vocabulary()->create(['language' => 'en', 'lookup' => 'bird', 'lookup_hash' => hash('sha256', 'bird')]);
    $foreignExample = $foreign->examples()->create(['text' => 'Private sentence.']);
    $own = $this->userRequest('POST', '/api/v1/me/vocabulary', ['word' => 'bird'])->assertCreated()->json('data.id');
    $example = $this->userRequest('POST', "/api/v1/me/vocabulary/$own/examples", ['text' => '<script>not executable</script>'])->assertCreated()->json('data.id');
    $this->userRequest('GET', "/api/v1/me/vocabulary/{$foreign->id}")->assertNotFound();
    $this->userRequest('POST', "/api/v1/me/vocabulary/{$foreign->id}/examples", ['text' => 'Intrusion'])->assertNotFound();
    $this->userRequest('PATCH', "/api/v1/me/vocabulary/$own/examples/{$foreignExample->id}", ['text' => 'Intrusion'])->assertNotFound();
    $this->userRequest('PATCH', "/api/v1/me/vocabulary/$own/examples/$example", ['text' => 'Updated'])->assertOk();
    $this->userRequest('POST', '/api/v1/me/history', ['word' => 'bird', 'client_event_id' => (string) Str::uuid()])->assertCreated();
    $this->userRequest('DELETE', "/api/v1/me/vocabulary/$own")->assertNoContent();
    $this->assertDatabaseMissing('user_vocabulary_examples', ['id' => $example]);
    expect($user->searchHistory()->count())->toBe(1);
    expect($foreignExample->fresh()->text)->toBe('Private sentence.');
});

test('history deduplicates retries without extending its exact thirty day window', function () {
    $this->freezeTime();
    $user = $this->loginUser();
    $payload = ['word' => 'bird', 'client_event_id' => (string) Str::uuid()];
    $created = $this->userRequest('POST', '/api/v1/me/history', $payload)->assertCreated()->json('data');
    $this->travel(29)->days();
    // A new login is necessary after the session lifetime, not a history timestamp change.
    $this->loginUser($user);
    $this->userRequest('POST', '/api/v1/me/history', $payload)->assertOk()->assertJsonPath('data.expires_at', $created['expires_at']);
    $this->userRequest('POST', '/api/v1/me/history', [...$payload, 'word' => 'other'])->assertConflict();
    $this->travel(1)->days();
    $this->loginUser($user);
    $this->userRequest('GET', '/api/v1/me/history')->assertOk()->assertJsonCount(0, 'data');
    $this->userRequest('DELETE', '/api/v1/me/history/'.$created['id'])->assertNotFound();
    expect(SearchHistory::count())->toBe(1);
    $this->artisan('users:prune-search-history')->assertSuccessful();
    expect(SearchHistory::count())->toBe(0);
    $this->artisan('users:prune-search-history')->assertSuccessful();
});

test('history deletion and pagination cannot expose another user', function () {
    $user = $this->loginUser();
    $other = User::factory()->create();
    $foreign = $other->searchHistory()->create(['client_event_id' => (string) Str::uuid(), 'language' => 'en', 'lookup' => 'private', 'searched_at' => now(), 'expires_at' => now()->addDays(30)]);
    $this->userRequest('DELETE', '/api/v1/me/history/'.$foreign->id)->assertNotFound();
    $this->userRequest('GET', '/api/v1/me/history?per_page=51')->assertUnprocessable();
    $this->userRequest('POST', '/api/v1/me/history', ['word' => 'bird', 'client_event_id' => (string) Str::uuid(), 'searched_at' => now()->toIso8601String()])->assertUnprocessable();
    $this->userRequest('DELETE', '/api/v1/me/history')->assertNoContent();
    expect($foreign->fresh())->not->toBeNull();
});

test('account deletion removes private rows passkeys and polymorphic tokens', function () {
    $user = $this->loginUser();
    $v = $user->vocabulary()->create(['language' => 'en', 'lookup' => 'bird', 'lookup_hash' => hash('sha256', 'bird')]);
    $v->examples()->create(['text' => 'Personal']);
    $user->searchHistory()->create(['client_event_id' => (string) Str::uuid(), 'language' => 'en', 'lookup' => 'bird', 'searched_at' => now(), 'expires_at' => now()->addDays(30)]);
    $user->passkeys()->create(['name' => 'fixture', 'credential_id' => 'fixture-id', 'credential' => []]);
    $user->createToken('fixture', ['profile:read'], now()->addDay());
    $this->userRequest('DELETE', '/api/v1/me')->assertNoContent();
    foreach (['user_vocabulary', 'user_vocabulary_examples', 'search_history', 'passkeys', 'personal_access_tokens'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    expect($user->fresh())->toBeNull();
    $this->userRequest('GET', '/api/v1/me')->assertUnauthorized();
});

test('cleanup crosses batch boundaries without deleting unexpired events', function () {
    $user = User::factory()->create();
    $rows = [];
    for ($i = 0; $i < 1001; $i++) {
        $rows[] = ['user_id' => $user->id, 'client_event_id' => (string) Str::uuid(), 'language' => 'en', 'lookup' => 'fixture', 'searched_at' => now()->subDays(31), 'expires_at' => now()->subDay()];
    }
    SearchHistory::insert($rows);
    $fresh = $user->searchHistory()->create(['client_event_id' => (string) Str::uuid(), 'language' => 'en', 'lookup' => 'fresh', 'searched_at' => now(), 'expires_at' => now()->addDays(30)]);
    $this->artisan('users:prune-search-history')->expectsOutput('Deleted 1001 expired search events.')->assertSuccessful();
    expect(SearchHistory::count())->toBe(1);
    expect($fresh->fresh())->not->toBeNull();
});
