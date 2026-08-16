<?php

namespace TackleCodex;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Laravel\Ai\AiManager;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use TackleCodex\Auth\CodexTokenStore;
use TackleCodex\Commands\CodexStatusCommand;
use TackleCodex\Gateway\CodexGateway;

class TackleCodexServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('tackle-codex')
            ->hasConfigFile()
            ->hasCommand(CodexStatusCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(CodexTokenStore::class, function (Application $app): CodexTokenStore {
            return new CodexTokenStore($app['config']->get('tackle-codex', []));
        });
    }

    public function packageBooted(): void
    {
        $this->app->afterResolving(AiManager::class, fn (AiManager $ai) => $this->extendAi($ai));

        // afterResolving will not fire for a manager resolved before boot.
        if ($this->app->resolved(AiManager::class)) {
            $this->extendAi($this->app->make(AiManager::class));
        }

        $this->registerTacklePricing();
        $this->guardTackleModelDefault();
    }

    /**
     * Register the "codex" driver with the laravel/ai manager.
     */
    protected function extendAi(AiManager $ai): void
    {
        $ai->extend('codex', function (Application $app, array $config): CodexProvider {
            return new CodexProvider(
                $app->make(CodexTokenStore::class),
                new CodexGateway($app['events']),
                array_merge($config, ['codex' => $app['config']->get('tackle-codex', [])]),
                $app->make(Dispatcher::class),
            );
        });
    }

    /**
     * Teach Tackle's model catalog the Codex models so budget enforcement and
     * the /model picker know them. In chatgpt mode usage is covered by the
     * ChatGPT plan, so the rates are zero.
     */
    protected function registerTacklePricing(): void
    {
        $config = $this->app['config'];

        if (! $config->has('tackle.pricing')) {
            return;
        }

        $mode = $config->get('tackle-codex.auth', 'auto');

        $chatGpt = $mode === 'chatgpt'
            || ($mode === 'auto' && $this->app->make(CodexTokenStore::class)->hasChatGptTokens());

        if (! $chatGpt) {
            return;
        }

        // Model names contain dots, so the pricing array must be written
        // wholesale — config()->set() would treat the dots as nesting.
        $models = $config->get('tackle.pricing.models', []);

        foreach ($config->get('tackle-codex.models.known', []) as $model) {
            if (! array_key_exists($model, $models)) {
                $models[$model] = ['input' => 0.0, 'output' => 0.0];
            }
        }

        $config->set('tackle.pricing.models', $models);
    }

    /**
     * Tackle pins the model from its own config, whose default is a Claude
     * model. When the provider is codex, a Claude model name can only be a
     * leftover default — swap it for the Codex default rather than letting
     * the backend reject every request.
     */
    protected function guardTackleModelDefault(): void
    {
        $config = $this->app['config'];

        if ($config->get('tackle.provider') !== 'codex') {
            return;
        }

        if (str_starts_with((string) $config->get('tackle.model'), 'claude')) {
            $config->set('tackle.model', $config->get('tackle-codex.models.default', 'gpt-5.6-terra'));
        }
    }
}
