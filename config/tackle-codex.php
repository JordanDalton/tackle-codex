<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Mode
    |--------------------------------------------------------------------------
    |
    | How the codex provider authenticates with OpenAI.
    |
    |   auto     (default) use "chatgpt" when a usable Codex CLI auth file is
    |            found, otherwise fall back to "api-key"
    |   chatgpt  sign-in-with-ChatGPT tokens from the Codex CLI auth file —
    |            requests run against the ChatGPT Codex backend on your
    |            ChatGPT plan, not metered API billing
    |   api-key  a regular OpenAI API key against the public API
    |
    */

    'auth' => env('CODEX_AUTH', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Codex CLI Auth File
    |--------------------------------------------------------------------------
    |
    | Path to the auth file written by `codex login`. When null, the provider
    | looks in $CODEX_HOME/auth.json, then ~/.codex/auth.json. Tokens are
    | refreshed automatically and written back to this file, so the CLI and
    | Tackle share one login.
    |
    */

    'auth_file' => env('CODEX_AUTH_FILE'),

    /*
    |--------------------------------------------------------------------------
    | API Key Mode
    |--------------------------------------------------------------------------
    */

    'api_key' => env('CODEX_API_KEY', env('OPENAI_API_KEY')),

    'api_base_url' => env('CODEX_API_BASE_URL', 'https://api.openai.com/v1'),

    /*
    |--------------------------------------------------------------------------
    | ChatGPT Codex Backend
    |--------------------------------------------------------------------------
    |
    | Endpoints used in "chatgpt" mode. These mirror the Codex CLI and may
    | change as OpenAI evolves the backend — they are config, not code, so a
    | change is an .env edit rather than a package release.
    |
    */

    'base_url' => env('CODEX_BASE_URL', 'https://chatgpt.com/backend-api/codex'),

    'originator' => env('CODEX_ORIGINATOR', 'codex_cli_rs'),

    'oauth' => [
        'token_url' => env('CODEX_OAUTH_TOKEN_URL', 'https://auth.openai.com/oauth/token'),
        'client_id' => env('CODEX_OAUTH_CLIENT_ID', 'app_EMoamEEZ73f0CkXaXp7hrann'),

        // Refresh the access token when it expires within this many seconds.
        'refresh_margin' => (int) env('CODEX_OAUTH_REFRESH_MARGIN', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The Codex model family served by this provider. "known" feeds Tackle's
    | model catalog (zero-cost in chatgpt mode — your plan covers usage).
    |
    */

    'models' => [
        'default' => env('CODEX_MODEL', 'gpt-5.6-terra'),
        'cheapest' => env('CODEX_MODEL_CHEAPEST', 'gpt-5.6-terra'),
        'smartest' => env('CODEX_MODEL_SMARTEST', 'gpt-5.6-terra'),

        'known' => [
            'gpt-5.6-terra',
        ],
    ],

];
