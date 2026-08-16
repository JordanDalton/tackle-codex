<?php

namespace TackleCodex\Tests;

use Laravel\Ai\AiServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use TackleCodex\TackleCodexServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            TackleCodexServiceProvider::class,
        ];
    }

    /**
     * Build an unsigned JWT with the given claims, shaped like a real token.
     */
    protected function fakeJwt(array $claims): string
    {
        $encode = fn (array $data): string => rtrim(
            strtr(base64_encode(json_encode($data)), '+/', '-_'), '='
        );

        return $encode(['alg' => 'none', 'typ' => 'JWT']).'.'.$encode($claims).'.sig';
    }

    /**
     * Write a Codex-CLI-shaped auth.json to a temp path and return the path.
     */
    protected function fakeAuthFile(array $overrides = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'codex-auth-').'.json';

        file_put_contents($path, json_encode(array_replace_recursive([
            'OPENAI_API_KEY' => null,
            'tokens' => [
                'id_token' => $this->fakeJwt([
                    'exp' => time() + 3600,
                    'https://api.openai.com/auth' => ['chatgpt_account_id' => 'acct-from-id-token'],
                ]),
                'access_token' => $this->fakeJwt(['exp' => time() + 3600]),
                'refresh_token' => 'refresh-123',
                'account_id' => 'acct-123',
            ],
            'last_refresh' => '2026-01-01T00:00:00Z',
        ], $overrides)));

        return $path;
    }
}
