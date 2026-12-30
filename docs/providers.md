# AI provider integration

ChatQuip – AI Website Assistant uses the WordPress AI Client on WordPress 7.0+
and ships with four direct server-side adapters and a demo provider for older
WordPress versions. The administrator selects one provider at a time under
**ChatQuip → AI Provider**. Only that provider handles chatbot messages; the
React widget always talks to the plugin's own REST endpoint and never to an AI
vendor.

## Architecture

```
AICBIO\AIService
  ├─ reads Settings::get()['provider']
  ├─ reads the AI context (custom or default)
  ├─ resolves that one adapter from AICBIO\Providers\Provider_Registry
  ├─ calls Chat_Provider::respond()
  └─ normalizes Chat_Response + metadata

AICBIO\Providers\CoreAIProvider (WordPress 7.0+)
  ├─ wp_ai_client_prompt()
  ├─ uses the provider configured under Settings → Connectors
  └─ no plugin-stored provider key

AICBIO\Providers\AbstractProvider (WordPress 6.6–6.9 / direct fallback)
  ├─ WordPress HTTP API requests (wp_remote_post)
  ├─ timeouts, transport/HTTP error handling, credential redaction
  ├─ conversation normalization and system prompt
  └─ shared token/temperature/model handling

AICBIO\Providers\{Gemini,Claude,OpenAI,DeepSeek}Provider
  ├─ endpoint and authentication headers
  ├─ provider-specific request payload
  └─ provider-specific response parsing
```

## WordPress AI Client

On WordPress 7.0+, `CoreAIProvider` is registered automatically. It calls
`wp_ai_client_prompt()` and lets WordPress route the request to the provider
configured under **Settings → Connectors**. ChatQuip does not store the
connector's credentials. The provider ID is `wordpress-ai`.

The direct adapters remain registered for WordPress 6.6–6.9 and as a
compatibility fallback. `Settings::defaults()` uses `wordpress-ai` when the site
already has a working connector; otherwise it starts with the demo provider.

On WordPress 7.2+, `Knowledge_Embeddings` uses `wp_ai_client_embedding()` when
available. The plugin's `openai` and `gemini` embedding providers map to the
core `openai` and `google` connectors. WordPress 6.6–7.1 uses the direct
embedding endpoints.

`AICBIO\Api_Key_Store` stores one encrypted, non-autoloaded option per provider:

```
aicbio_api_key_gemini
aicbio_api_key_claude
aicbio_api_key_openai
aicbio_api_key_deepseek
```

Keys are encrypted with `sodium_crypto_secretbox` when available, with
AES-256-GCM via OpenSSL as a fallback. The encryption secret is derived from
the site's WordPress salts. Admin responses only expose `hasKey: true|false`.

## Built-in providers

| ID | Class | Default model | Authentication |
| --- | --- | --- | --- |
| `wordpress-ai` | `CoreAIProvider` | Site default | WordPress Settings → Connectors |
| `gemini` | `GeminiProvider` | `gemini-3.8-flash` | `x-goog-api-key` |
| `claude` | `ClaudeProvider` | `claude-haiku-4-5` | `x-api-key` + `anthropic-version` |
| `openai` | `OpenAIProvider` | `gpt-4o-mini` | `Authorization: Bearer` |
| `deepseek` | `DeepSeekProvider` | `deepseek-chat` | `Authorization: Bearer` |
| `mock` | `Mock_Provider` | n/a | none |

Each adapter parses its reply text, model ID, finish reason and token usage into
`Chat_Response` metadata. Errors become `WP_Error` objects with safe messages.

## AI context / system instructions

Administrators edit the system context under **ChatQuip → AI Context**. The
predefined default is used on activation and whenever the saved context is
empty. The value is stored in the non-autoloaded `aicbio_ai_context` option.

`AIService::get_context()` is the single source of truth. Every chat request and
connection test receives `context['ai_context']`, and `AbstractProvider` maps it
to the provider-specific system instruction:

| Provider | System instruction location |
| --- | --- |
| WordPress AI Client | `using_system_instruction()`. |
| OpenAI / DeepSeek | First message with role `system`. |
| Claude | Top-level `system` field. |
| Gemini | `systemInstruction.parts[].text`. |

Visitor messages are always added as `user` or `assistant` conversation turns,
never merged into the system instruction. Switching providers does not change
the configured context. `aicbio_system_prompt` remains available as a final
filter on the context before it is sent.

## Adding another provider

### Option 1: a fully managed adapter

Extend `AbstractProvider` and implement the three provider-specific methods:

```php
namespace Acme;

use AICBIO\Providers\AbstractProvider;

final class AcmeProvider extends AbstractProvider {

    public function get_id(): string { return 'acme'; }

    public function get_label(): string { return 'Acme AI'; }

    public function get_description(): string {
        return 'An Acme chat model.';
    }

    public function get_default_model(): string { return 'acme-chat-1'; }

    protected function endpoint(): string {
        return 'https://api.acme.example/v1/chat';
    }

    protected function auth_headers(): array {
        return array( 'Authorization' => 'Bearer ' . $this->get_api_key() );
    }

    protected function build_payload( array $messages, array $context ): array {
        return array(
            'model'    => $this->get_model(),
            'messages' => $messages,
        );
    }

    protected function parse_response( array $body ): array|\WP_Error {
        if ( empty( $body['reply'] ) ) {
            return new \WP_Error( 'acme_empty', 'Acme returned no reply.' );
        }

        return array(
            'reply' => (string) $body['reply'],
            'model' => (string) ( $body['model'] ?? $this->get_model() ),
            'usage' => array(
                'prompt_tokens'     => (int) ( $body['usage']['input'] ?? 0 ),
                'completion_tokens' => (int) ( $body['usage']['output'] ?? 0 ),
                'total_tokens'      => (int) ( $body['usage']['total'] ?? 0 ),
            ),
        );
    }
}
```

Register it. Managed adapters automatically appear in the admin card grid and
reuse the encrypted key form and Test connection button:

```php
add_filter( 'aicbio_providers', function ( array $providers ): array {
    $providers['acme'] = new \Acme\AcmeProvider();
    return $providers;
} );
```

The provider ID must also be registered as managed so the encrypted key form
and key endpoints accept it:

```php
add_filter( 'aicbio_managed_providers', function ( array $providers ): array {
    $providers[] = 'acme';
    return $providers;
} );
```

Until then the admin UI treats it as an externally managed provider and the API
key form is hidden.

### Option 2: a custom chat provider

Extend `Chat_Provider` directly when another plugin owns the credentials and
request logic. The service still routes only the selected provider to it:

```php
add_filter( 'aicbio_providers', function ( array $providers ): array {
    $providers['internal'] = new class extends \AICBIO\Providers\Chat_Provider {
        public function get_id(): string { return 'internal'; }
        public function get_label(): string { return 'Internal assistant'; }

        public function respond( array $messages, array $context = array() ): \AICBIO\Providers\Chat_Response|\WP_Error {
            return new \AICBIO\Providers\Chat_Response( 'Hello from the internal service.' );
        }
    };

    return $providers;
} );
```

Return a `Chat_Response` on success or a `WP_Error` with a safe, user-facing
message on failure.

## Model and request filters

| Hook | Purpose |
| --- | --- |
| `aicbio_{provider}_model` | Change one provider's model. |
| `aicbio_provider_model` | Change any provider's model. |
| `aicbio_{provider}_endpoint` | Override one provider's endpoint. |
| `aicbio_gemini_thinking_level` | Gemini 3.6+ thinking effort: `low` (default), `medium` or `high`. |
| `aicbio_request_timeout` | Request timeout in seconds (default 30; test 20). |
| `aicbio_temperature` | Sampling temperature (ignored by Gemini 3.6+). |
| `aicbio_max_output_tokens` | Max output tokens (default 1024; test 32, 512 for Gemini thinking). |
| `aicbio_system_prompt` | Final filter for the active AI context before it is sent. |

## REST summary

All admin routes require `manage_options` and a valid `X-WP-Nonce`.

| Route | Method | Purpose |
| --- | --- | --- |
| `/wp-json/chatquip/v1/settings` | GET | Public frontend-safe settings. |
| `/wp-json/chatquip/v1/settings` | POST | Save presentation settings. |
| `/wp-json/chatquip/v1/chat` | POST | Public, rate-limited chat. Body `{ message, history[] }`. |
| `/wp-json/chatquip/v1/ai-provider` | POST | Select the active provider. |
| `/wp-json/chatquip/v1/ai-context` | POST | Save the custom AI context. |
| `/wp-json/chatquip/v1/ai-context/reset` | POST | Restore the predefined AI context. |
| `/wp-json/chatquip/v1/ai-provider/key` | POST | Save a provider key. |
| `/wp-json/chatquip/v1/ai-provider/key` | DELETE | Remove a provider key. |
| `/wp-json/chatquip/v1/ai-provider/test` | POST | Test the saved key. |

The `message` field is limited to the configured `max_message_length` (100–5000,
default 2000 characters). Longer requests return HTTP 400 with the
`aicbio_message_too_long` error code. History entries are truncated to the same
limit.

The public chat response is standardized:

```json
{ "reply": "**Hello!** How can I help?" }
```

Assistant replies may contain GitHub-flavored Markdown. The widget renders it
as safe React elements; raw HTML is skipped, remote images are not auto-loaded,
and links open in a new tab. `aicbio_chat_response` can add fields, but avoid
exposing provider internals or credentials.

## Other hooks

| Hook | Type | Purpose |
| --- | --- | --- |
| `aicbio_providers` | filter | Register provider objects. |
| `aicbio_should_display` | filter | Return false to suppress the widget. |
| `aicbio_rate_limit` | filter | Messages allowed per minute (default 30; 0 disables). |
| `aicbio_rate_limit_window` | filter | Rate limit window in seconds (default 60). |
| `aicbio_chat_response` | filter | Adjust the JSON returned by the chat endpoint. |
