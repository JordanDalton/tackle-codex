<?php

use Laravel\Ai\AiManager;
use TackleCodex\Auth\CodexAuthException;
use TackleCodex\CodexProvider;

it('registers the codex driver with the ai manager', function () {
    config()->set('ai.providers.codex', ['driver' => 'codex']);
    config()->set('tackle-codex.auth', 'api-key');
    config()->set('tackle-codex.api_key', 'sk-test');

    $provider = app(AiManager::class)->textProvider('codex');

    expect($provider)->toBeInstanceOf(CodexProvider::class)
        ->and($provider->name())->toBe('codex')
        ->and($provider->driver())->toBe('codex');
});

it('resolves even without a providers entry in config/ai.php', function () {
    config()->set('tackle-codex.auth', 'api-key');
    config()->set('tackle-codex.api_key', 'sk-test');

    expect(app(AiManager::class)->textProvider('codex'))->toBeInstanceOf(CodexProvider::class);
});

it('uses the api key against the public api in api-key mode', function () {
    config()->set('tackle-codex.auth', 'api-key');
    config()->set('tackle-codex.api_key', 'sk-test');

    $provider = app(AiManager::class)->textProvider('codex');

    expect($provider->usesChatGpt())->toBeFalse()
        ->and($provider->providerCredentials())->toBe(['key' => 'sk-test'])
        ->and($provider->additionalConfiguration()['url'])->toBe('https://api.openai.com/v1');
});

it('fails loudly in api-key mode without a key', function () {
    config()->set('tackle-codex.auth', 'api-key');
    config()->set('tackle-codex.api_key', null);

    app(AiManager::class)->textProvider('codex')->providerCredentials();
})->throws(CodexAuthException::class, 'no key is configured');

it('targets the codex backend statelessly with chatgpt tokens', function () {
    config()->set('tackle-codex.auth', 'chatgpt');
    config()->set('tackle-codex.auth_file', $this->fakeAuthFile());

    $provider = app(AiManager::class)->textProvider('codex');

    expect($provider->usesChatGpt())->toBeTrue()
        ->and($provider->accountId())->toBe('acct-123')
        ->and($provider->additionalConfiguration()['url'])->toBe('https://chatgpt.com/backend-api/codex')
        ->and($provider->additionalConfiguration()['store'])->toBeFalse()
        ->and($provider->providerCredentials()['key'])->toContain('.');
});

it('auto mode picks chatgpt when tokens exist', function () {
    config()->set('tackle-codex.auth', 'auto');
    config()->set('tackle-codex.auth_file', $this->fakeAuthFile());
    config()->set('tackle-codex.api_key', 'sk-test');

    expect(app(AiManager::class)->textProvider('codex')->usesChatGpt())->toBeTrue();
});

it('auto mode falls back to api-key when no tokens exist', function () {
    config()->set('tackle-codex.auth', 'auto');
    config()->set('tackle-codex.auth_file', '/nonexistent/auth.json');
    config()->set('tackle-codex.api_key', 'sk-test');

    $provider = app(AiManager::class)->textProvider('codex');

    expect($provider->usesChatGpt())->toBeFalse()
        ->and($provider->providerCredentials())->toBe(['key' => 'sk-test']);
});

it('exposes codex model defaults', function () {
    config()->set('tackle-codex.auth', 'api-key');
    config()->set('tackle-codex.api_key', 'sk-test');

    $provider = app(AiManager::class)->textProvider('codex');

    expect($provider->defaultTextModel())->toBe('gpt-5.6-terra')
        ->and($provider->cheapestTextModel())->toBe('gpt-5.6-terra');
});
