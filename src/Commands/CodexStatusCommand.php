<?php

namespace TackleCodex\Commands;

use Illuminate\Console\Command;
use Laravel\Ai\AiManager;
use TackleCodex\Auth\CodexAuthException;
use TackleCodex\Auth\CodexTokenStore;
use TackleCodex\CodexProvider;
use Throwable;

class CodexStatusCommand extends Command
{
    protected $signature = 'codex:status';

    protected $description = 'Show how the Codex provider will authenticate and which model it will use';

    public function handle(CodexTokenStore $tokens, AiManager $ai): int
    {
        try {
            $provider = $ai->textProvider('codex');
        } catch (Throwable $e) {
            $this->components->error('The codex provider could not be resolved: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $provider instanceof CodexProvider) {
            $this->components->error('The "codex" provider name resolves to ['.$provider::class.'] — check config/ai.php.');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Mode', $provider->usesChatGpt() ? 'chatgpt (plan-covered)' : 'api-key (metered)');
        $this->components->twoColumnDetail('Default model', $provider->defaultTextModel());

        if ($provider->usesChatGpt()) {
            $this->components->twoColumnDetail('Auth file', $tokens->path());

            try {
                $account = $provider->accountId();
                $this->components->twoColumnDetail('Account', $account ? substr($account, 0, 8).'…' : 'unknown');

                $expires = $tokens->expiresAt();
                $this->components->twoColumnDetail(
                    'Access token',
                    $expires === null
                        ? 'present (expiry unknown)'
                        : ($expires > time() ? 'valid, expires '.gmdate('Y-m-d H:i \U\T\C', $expires) : 'expired — will refresh on next use'),
                );

                $this->components->info('Codex will run on your ChatGPT plan. Usage records as $0 in Tackle\'s budget.');
            } catch (CodexAuthException $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }
        } else {
            try {
                $provider->providerCredentials();
                $this->components->twoColumnDetail('API key', 'configured');
                $this->components->info('Codex will run against the OpenAI API with metered billing.');
            } catch (CodexAuthException $e) {
                $this->components->error($e->getMessage());
                $this->components->bulletList([
                    'Run `codex login` to use your ChatGPT plan, or',
                    'set OPENAI_API_KEY / CODEX_API_KEY for api-key mode.',
                ]);

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
