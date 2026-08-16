<?php

use Illuminate\Support\Facades\Http;
use TackleCodex\Auth\CodexAuthException;
use TackleCodex\Auth\CodexTokenStore;

function storeFor(string $path, array $config = []): CodexTokenStore
{
    return new CodexTokenStore(array_replace_recursive([
        'auth_file' => $path,
        'oauth' => [
            'token_url' => 'https://auth.test/oauth/token',
            'client_id' => 'client-abc',
            'refresh_margin' => 300,
        ],
    ], $config));
}

it('reports no tokens when the auth file is missing', function () {
    $store = storeFor('/nonexistent/auth.json');

    expect($store->hasChatGptTokens())->toBeFalse();
});

it('returns the access token when it is not near expiry', function () {
    $path = $this->fakeAuthFile();
    $store = storeFor($path);

    Http::fake();

    expect($store->hasChatGptTokens())->toBeTrue()
        ->and($store->accessToken())->toBe(json_decode(file_get_contents($path), true)['tokens']['access_token']);

    Http::assertNothingSent();
});

it('prefers the stored account id and falls back to the id token claim', function () {
    $store = storeFor($this->fakeAuthFile());
    expect($store->accountId())->toBe('acct-123');

    $store = storeFor($this->fakeAuthFile(['tokens' => ['account_id' => null]]));
    expect($store->accountId())->toBe('acct-from-id-token');
});

it('refreshes an expiring access token and writes the new tokens back', function () {
    $path = $this->fakeAuthFile([
        'tokens' => ['access_token' => $this->fakeJwt(['exp' => time() + 60])],
    ]);
    $store = storeFor($path);

    $newToken = $this->fakeJwt(['exp' => time() + 7200]);

    Http::fake([
        'https://auth.test/oauth/token' => Http::response([
            'access_token' => $newToken,
            'refresh_token' => 'refresh-456',
        ]),
    ]);

    expect($store->accessToken())->toBe($newToken);

    Http::assertSent(fn ($request) => $request->url() === 'https://auth.test/oauth/token'
        && $request['grant_type'] === 'refresh_token'
        && $request['client_id'] === 'client-abc'
        && $request['refresh_token'] === 'refresh-123');

    $written = json_decode(file_get_contents($path), true);

    expect($written['tokens']['access_token'])->toBe($newToken)
        ->and($written['tokens']['refresh_token'])->toBe('refresh-456')
        ->and($written['tokens']['account_id'])->toBe('acct-123')
        ->and($written['OPENAI_API_KEY'])->toBeNull()
        ->and($written['last_refresh'])->not->toBe('2026-01-01T00:00:00Z');
});

it('throws a clear error when the refresh endpoint rejects the request', function () {
    $store = storeFor($this->fakeAuthFile([
        'tokens' => ['access_token' => $this->fakeJwt(['exp' => time() - 10])],
    ]));

    Http::fake(['https://auth.test/oauth/token' => Http::response(['error' => 'invalid_grant'], 401)]);

    $store->accessToken();
})->throws(CodexAuthException::class, 'Refreshing the ChatGPT access token failed');

it('throws a clear error for a malformed auth file', function () {
    $path = tempnam(sys_get_temp_dir(), 'codex-auth-').'.json';
    file_put_contents($path, 'not json');

    storeFor($path)->accessToken();
})->throws(CodexAuthException::class, 'could not be parsed');
