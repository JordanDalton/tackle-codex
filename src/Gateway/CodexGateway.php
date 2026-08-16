<?php

namespace TackleCodex\Gateway;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Gateway\OpenAi\OpenAiGateway;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Providers\Provider;
use RuntimeException;
use TackleCodex\CodexProvider;

/**
 * OpenAI Responses gateway pointed at the ChatGPT Codex backend.
 *
 * The Codex backend speaks the same Responses API dialect as the public API,
 * with three differences this gateway absorbs: ChatGPT bearer tokens plus
 * account/originator headers, a different base URL, and streaming-only
 * responses (non-streaming calls are served by draining a stream).
 */
class CodexGateway extends OpenAiGateway
{
    /**
     * {@inheritdoc}
     */
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        $client = parent::client($provider, $timeout);

        if ($provider instanceof CodexProvider && $provider->usesChatGpt()) {
            $client = $client->withHeaders(array_filter([
                'chatgpt-account-id' => $provider->accountId(),
                'OpenAI-Beta' => 'responses=experimental',
                'originator' => $provider->originator(),
                'session_id' => (string) Str::uuid(),
            ]));
        }

        return $client;
    }

    /**
     * {@inheritdoc}
     *
     * The ChatGPT Codex backend only serves streamed responses, so in chatgpt
     * mode a non-streaming step is fulfilled by draining the stream and
     * returning its final step response.
     */
    public function generateTextStep(
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        ?int $timeout,
        StepContext $stepContext,
    ): StepResponse {
        if (! ($provider instanceof CodexProvider && $provider->usesChatGpt())) {
            return parent::generateTextStep(
                $provider, $model, $instructions, $messages,
                $tools, $schema, $options, $timeout, $stepContext,
            );
        }

        $stream = $this->generateStreamStep(
            (string) Str::uuid(), $provider, $model, $instructions,
            $messages, $tools, $schema, $options, $timeout, $stepContext,
        );

        foreach ($stream as $event) {
            // Drain — only the final step response matters here.
        }

        return $stream->getReturn() ?? throw new RuntimeException(
            'The Codex backend stream ended without a final response.'
        );
    }
}
