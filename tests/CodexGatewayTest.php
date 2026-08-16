<?php

use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiManager;
use Laravel\Ai\Providers\Provider;
use TackleCodex\Gateway\CodexGateway;

function probeGateway(): CodexGateway
{
    return new class(app('events')) extends CodexGateway
    {
        public function probe(Provider $provider): void
        {
            $this->client($provider)->post('responses', ['model' => 'probe']);
        }
    };
}

it('sends chatgpt auth headers to the codex backend in chatgpt mode', function () {
    config()->set('tackle-codex.auth', 'chatgpt');
    config()->set('tackle-codex.auth_file', $this->fakeAuthFile());

    Http::fake(['chatgpt.com/*' => Http::response(['ok' => true])]);

    probeGateway()->probe(app(AiManager::class)->textProvider('codex'));

    Http::assertSent(fn ($request) => $request->url() === 'https://chatgpt.com/backend-api/codex/responses'
        && $request->hasHeader('chatgpt-account-id', 'acct-123')
        && $request->hasHeader('OpenAI-Beta', 'responses=experimental')
        && $request->hasHeader('originator', 'codex_cli_rs')
        && $request->hasHeader('session_id')
        && str_starts_with($request->header('Authorization')[0] ?? '', 'Bearer '));
});

it('sends a plain bearer key to the public api in api-key mode', function () {
    config()->set('tackle-codex.auth', 'api-key');
    config()->set('tackle-codex.api_key', 'sk-test');

    Http::fake(['api.openai.com/*' => Http::response(['ok' => true])]);

    probeGateway()->probe(app(AiManager::class)->textProvider('codex'));

    Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses'
        && ($request->header('Authorization')[0] ?? '') === 'Bearer sk-test'
        && ! $request->hasHeader('chatgpt-account-id'));
});
