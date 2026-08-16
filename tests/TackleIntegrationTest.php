<?php

use TackleCodex\TackleCodexServiceProvider;

function bootTackleIntegration(): void
{
    // Simulate core Tackle's config being present, then re-run the
    // integration hooks the way packageBooted() does.
    $provider = new TackleCodexServiceProvider(app());
    $reflect = new ReflectionClass($provider);

    foreach (['registerTacklePricing', 'guardTackleModelDefault'] as $method) {
        $m = $reflect->getMethod($method);
        $m->setAccessible(true);
        $m->invoke($provider);
    }
}

it('registers zero-cost pricing for codex models despite dots in their names', function () {
    config()->set('tackle', ['pricing' => ['models' => ['existing-model' => ['input' => 1.0, 'output' => 2.0]]]]);
    config()->set('tackle-codex.auth', 'chatgpt');
    config()->set('tackle-codex.auth_file', $this->fakeAuthFile());

    bootTackleIntegration();

    expect(config('tackle.pricing.models'))->toBe([
        'existing-model' => ['input' => 1.0, 'output' => 2.0],
        'gpt-5.6-terra' => ['input' => 0.0, 'output' => 0.0],
    ]);
});

it('does not register zero-cost pricing in api-key mode', function () {
    config()->set('tackle', ['pricing' => ['models' => []]]);
    config()->set('tackle-codex.auth', 'api-key');

    bootTackleIntegration();

    expect(config('tackle.pricing.models'))->toBe([]);
});

it('replaces a leftover claude model default when the provider is codex', function () {
    config()->set('tackle', ['provider' => 'codex', 'model' => 'claude-sonnet-4-6']);

    bootTackleIntegration();

    expect(config('tackle.model'))->toBe('gpt-5.6-terra');
});

it('leaves an explicit codex model choice alone', function () {
    config()->set('tackle', ['provider' => 'codex', 'model' => 'gpt-5.6-terra-preview']);

    bootTackleIntegration();

    expect(config('tackle.model'))->toBe('gpt-5.6-terra-preview');
});

it('does not touch the model for other providers', function () {
    config()->set('tackle', ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6']);

    bootTackleIntegration();

    expect(config('tackle.model'))->toBe('claude-sonnet-4-6');
});
