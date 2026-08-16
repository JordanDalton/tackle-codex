<?php

namespace TackleCodex\Auth;

use RuntimeException;

class CodexAuthException extends RuntimeException
{
    public static function missingAuthFile(string $path): self
    {
        return new self(
            "No Codex auth file found at [{$path}]. Run `codex login` (the Codex CLI), ".
            'or set CODEX_AUTH=api-key with an OPENAI_API_KEY / CODEX_API_KEY.'
        );
    }

    public static function malformedAuthFile(string $path): self
    {
        return new self(
            "The Codex auth file at [{$path}] could not be parsed or is missing its tokens. ".
            'Run `codex login` to recreate it.'
        );
    }

    public static function refreshFailed(string $reason): self
    {
        return new self(
            "Refreshing the ChatGPT access token failed: {$reason}. ".
            'Run `codex login` to re-authenticate.'
        );
    }

    public static function missingApiKey(): self
    {
        return new self(
            'Codex is in api-key mode but no key is configured. '.
            'Set OPENAI_API_KEY or CODEX_API_KEY in your .env.'
        );
    }
}
