<?php

namespace TackleCodex;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Contracts\Gateway\Gateway;
use Laravel\Ai\Providers\OpenAiProvider;
use TackleCodex\Auth\CodexAuthException;
use TackleCodex\Auth\CodexTokenStore;

/**
 * A laravel/ai text provider for OpenAI's Codex models.
 *
 * In "chatgpt" mode requests are authenticated with sign-in-with-ChatGPT
 * tokens (shared with the Codex CLI) against the ChatGPT Codex backend —
 * usage is covered by the ChatGPT plan. In "api-key" mode it behaves like the
 * stock OpenAI provider pointed at the Codex model family.
 */
class CodexProvider extends OpenAiProvider
{
    protected ?bool $chatGptMode = null;

    public function __construct(
        protected CodexTokenStore $tokenStore,
        Gateway $gateway,
        array $config,
        Dispatcher $events,
    ) {
        parent::__construct($gateway, $config, $events);
    }

    /**
     * Whether requests run on the ChatGPT plan rather than the metered API.
     */
    public function usesChatGpt(): bool
    {
        return $this->chatGptMode ??= match ($this->codexConfig('auth', 'auto')) {
            'chatgpt' => true,
            'api-key' => false,
            default => $this->tokenStore->hasChatGptTokens(),
        };
    }

    /**
     * The ChatGPT account the current tokens belong to, when known.
     */
    public function accountId(): ?string
    {
        return $this->usesChatGpt() ? $this->tokenStore->accountId() : null;
    }

    /**
     * The originator header value the Codex backend expects.
     */
    public function originator(): string
    {
        return $this->codexConfig('originator', 'codex_cli_rs');
    }

    /**
     * The token store backing chatgpt mode.
     */
    public function tokenStore(): CodexTokenStore
    {
        return $this->tokenStore;
    }

    /**
     * {@inheritdoc}
     */
    public function providerCredentials(): array
    {
        if ($this->usesChatGpt()) {
            return ['key' => $this->tokenStore->accessToken()];
        }

        $key = $this->config['key'] ?? $this->codexConfig('api_key');

        if (blank($key)) {
            throw CodexAuthException::missingApiKey();
        }

        return ['key' => $key];
    }

    /**
     * {@inheritdoc}
     *
     * The gateway reads `url` (base URL) and `store` (statefulness) from
     * here — chatgpt mode targets the Codex backend and is always stateless.
     */
    public function additionalConfiguration(): array
    {
        $config = parent::additionalConfiguration();

        if ($this->usesChatGpt()) {
            $config['url'] = $this->codexConfig('base_url', 'https://chatgpt.com/backend-api/codex');
            $config['store'] = false;

            return $config;
        }

        $config['url'] ??= $this->codexConfig('api_base_url', 'https://api.openai.com/v1');

        return $config;
    }

    /**
     * {@inheritdoc}
     */
    public function defaultTextModel(): string
    {
        return $this->config['models']['text']['default']
            ?? $this->codexConfig('models.default', 'gpt-5.6-terra');
    }

    /**
     * {@inheritdoc}
     */
    public function cheapestTextModel(): string
    {
        return $this->config['models']['text']['cheapest']
            ?? $this->codexConfig('models.cheapest', 'gpt-5.6-terra');
    }

    /**
     * {@inheritdoc}
     */
    public function smartestTextModel(): string
    {
        return $this->config['models']['text']['smartest']
            ?? $this->codexConfig('models.smartest', 'gpt-5.6-terra');
    }

    /**
     * Read a value from the package configuration merged into this provider.
     */
    protected function codexConfig(string $key, mixed $default = null): mixed
    {
        return data_get($this->config['codex'] ?? [], $key, $default);
    }
}
