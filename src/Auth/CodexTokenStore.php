<?php

namespace TackleCodex\Auth;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads, refreshes, and writes back the Codex CLI's auth.json, so Tackle and
 * the `codex` CLI share a single sign-in-with-ChatGPT session.
 *
 * Expected file shape (written by `codex login`):
 *
 *   {
 *     "OPENAI_API_KEY": null,
 *     "tokens": {
 *       "id_token": "...",
 *       "access_token": "...",
 *       "refresh_token": "...",
 *       "account_id": "..."
 *     },
 *     "last_refresh": "2026-01-01T00:00:00Z"
 *   }
 */
class CodexTokenStore
{
    /** @var array<string, mixed>|null */
    protected ?array $contents = null;

    public function __construct(protected array $config) {}

    /**
     * The resolved path of the Codex auth file.
     */
    public function path(): string
    {
        if (filled($this->config['auth_file'] ?? null)) {
            return $this->config['auth_file'];
        }

        $home = getenv('CODEX_HOME') ?: (($_SERVER['HOME'] ?? getenv('HOME') ?: '~').'/.codex');

        return rtrim($home, '/').'/auth.json';
    }

    /**
     * Whether a usable ChatGPT token set exists on disk.
     */
    public function hasChatGptTokens(): bool
    {
        try {
            return filled($this->read()['tokens']['access_token'] ?? null);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Get a currently-valid access token, refreshing if it is near expiry.
     */
    public function accessToken(): string
    {
        $tokens = $this->tokens();

        if ($this->expiresWithin($tokens['access_token'], $this->config['oauth']['refresh_margin'] ?? 300)) {
            $tokens = $this->refresh();
        }

        return $tokens['access_token'];
    }

    /**
     * The ChatGPT account id the tokens belong to, when known.
     */
    public function accountId(): ?string
    {
        $tokens = $this->tokens();

        return $tokens['account_id']
            ?? $this->claims($tokens['id_token'] ?? '')['https://api.openai.com/auth']['chatgpt_account_id']
            ?? null;
    }

    /**
     * The unix timestamp the current access token expires at, if parseable.
     */
    public function expiresAt(): ?int
    {
        $exp = $this->claims($this->tokens()['access_token'])['exp'] ?? null;

        return is_numeric($exp) ? (int) $exp : null;
    }

    /**
     * Exchange the refresh token for fresh tokens and persist them.
     *
     * @return array<string, mixed> the refreshed token set
     */
    public function refresh(): array
    {
        $tokens = $this->tokens();

        if (blank($tokens['refresh_token'] ?? null)) {
            throw CodexAuthException::refreshFailed('no refresh token in the auth file');
        }

        try {
            $response = Http::asJson()->post($this->config['oauth']['token_url'], [
                'grant_type' => 'refresh_token',
                'client_id' => $this->config['oauth']['client_id'],
                'refresh_token' => $tokens['refresh_token'],
                'scope' => 'openid profile email',
            ])->throw();
        } catch (Throwable $e) {
            throw CodexAuthException::refreshFailed($e->getMessage());
        }

        $fresh = $response->json();

        $tokens = array_filter([
            'id_token' => $fresh['id_token'] ?? $tokens['id_token'] ?? null,
            'access_token' => $fresh['access_token'] ?? null,
            'refresh_token' => $fresh['refresh_token'] ?? $tokens['refresh_token'],
            'account_id' => $tokens['account_id'] ?? null,
        ], fn ($value) => $value !== null);

        if (blank($tokens['access_token'] ?? null)) {
            throw CodexAuthException::refreshFailed('the token endpoint returned no access token');
        }

        $this->write($tokens);

        return $tokens;
    }

    /**
     * The current token set from the auth file.
     *
     * @return array<string, mixed>
     */
    protected function tokens(): array
    {
        $tokens = $this->read()['tokens'] ?? null;

        if (blank($tokens['access_token'] ?? null)) {
            throw CodexAuthException::malformedAuthFile($this->path());
        }

        return $tokens;
    }

    /**
     * @return array<string, mixed>
     */
    protected function read(): array
    {
        if ($this->contents !== null) {
            return $this->contents;
        }

        $path = $this->path();

        if (! is_file($path)) {
            throw CodexAuthException::missingAuthFile($path);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw CodexAuthException::malformedAuthFile($path);
        }

        return $this->contents = $decoded;
    }

    /**
     * Persist refreshed tokens, preserving unrelated keys the CLI stores.
     *
     * @param  array<string, mixed>  $tokens
     */
    protected function write(array $tokens): void
    {
        $contents = array_merge($this->read(), [
            'tokens' => array_merge($this->read()['tokens'] ?? [], $tokens),
            'last_refresh' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        $path = $this->path();
        $temp = $path.'.tmp-'.getmypid();

        file_put_contents($temp, json_encode($contents, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod($temp, 0600);
        rename($temp, $path);

        $this->contents = $contents;
    }

    /**
     * Whether the given JWT expires within the given number of seconds.
     * Unparseable tokens are treated as non-expiring; the API will reject
     * them with a clear error if they are in fact stale.
     */
    protected function expiresWithin(string $jwt, int $seconds): bool
    {
        $exp = $this->claims($jwt)['exp'] ?? null;

        return is_numeric($exp) && ((int) $exp - time()) < $seconds;
    }

    /**
     * Decode a JWT's payload claims without verifying its signature — we only
     * read metadata (expiry, account id) from tokens we already hold.
     *
     * @return array<string, mixed>
     */
    protected function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return [];
        }

        $payload = json_decode(
            (string) base64_decode(strtr($parts[1], '-_', '+/'), false),
            true
        );

        return is_array($payload) ? $payload : [];
    }
}
