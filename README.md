# ChatQuip – AI Website Assistant

A real, installable WordPress plugin that adds a customizable AI chatbot widget
built with React. On WordPress 7.0+ it uses the core WordPress AI Client and the
provider configured under Settings → Connectors. WordPress 6.6–6.9 is supported
with the built-in direct adapters for Google Gemini, Anthropic Claude, OpenAI and
DeepSeek.

## Requirements

- WordPress 6.6+ (WordPress 7.0+ recommended for the core AI Client)
- PHP 8.0+
- Node.js 20+ and npm (development only)
- Composer for PHP dependencies (run `composer install` after a fresh checkout; the packaged ZIP includes `vendor/`)

## Install

The compiled assets in `assets/build/` are part of the repository, so the plugin
can be installed without running a build:

1. Copy this folder to `wp-content/plugins/chatquip/`.
2. Activate **ChatQuip – AI Website Assistant** in the Plugins
   screen.
3. Open **ChatQuip** in the admin menu.

To create an installable ZIP:

```bash
make package
```

This produces `build/chatquip.zip` inside the plugin folder. `make release` rebuilds
the JS/CSS assets first, then packages the ZIP (equivalent to `npm run build`
followed by `./build-plugin.sh`).

## WordPress.org directory assets

The plugin icons in `wporg-assets/` are for the WordPress.org directory page,
not the plugin ZIP. Upload them separately through SVN with `make svn-assets`.
The build script excludes this directory.

## Publish to WordPress.org SVN

The WordPress.org plugin repository is separate from Git and is checked out
under `build/svn` (ignored by Git).

1. Copy `.env.example` to `.env` and fill in `WP_SVN_USERNAME` and
   `WP_SVN_PASSWORD`. Use a WordPress.org application password if the account
   has two-factor authentication enabled. `.env` is ignored by Git; never commit
   it.
2. Run `make svn-check` to validate the credentials and check out or update
   `build/svn`.
3. Run `make svn-release` to rebuild the ZIP, sync its contents to `trunk`,
   commit, and create `tags/<Stable tag>`. It refuses to overwrite an existing
   tag, so bump the version before releasing again.
4. Run `make svn-assets` to copy `wporg-assets/icon-*.png` to the repository's
   top-level `assets/` directory and commit only when something changed.

`make svn-deploy` runs both `svn-release` and `svn-assets`. Use
`make svn-status` to inspect pending working-copy changes.

## AI providers

On WordPress 7.0+, open **Settings → Connectors** to configure the site's AI
provider, then open **ChatQuip → AI Provider** and select **WordPress AI Client**.
WordPress manages the connection and credentials; ChatQuip does not store a
provider key. The core client chooses a compatible model from the site's
connector configuration.

On WordPress 6.6–6.9, or when a direct adapter is selected, open
**ChatQuip → AI Provider**, save the provider API key and test the connection.
Exactly one provider is active at a time and only that provider receives chatbot
requests. Switching providers takes effect immediately and keeps every
previously saved key.

| Direct provider | Default model | API key page |
| --- | --- | --- |
| Google Gemini | `gemini-3.8-flash` | https://aistudio.google.com/app/apikey |
| Anthropic Claude | `claude-haiku-4-5` | https://console.anthropic.com/settings/keys |
| OpenAI | `gpt-4o-mini` | https://platform.openai.com/api-keys |
| DeepSeek | `deepseek-chat` | https://platform.deepseek.com/api_keys |

The built-in demo provider remains available for testing the widget without an
API key. Direct adapter traffic happens in PHP through `wp_remote_post()`; on
WordPress 7.0+, the core AI Client handles provider routing. The React widget
only calls the plugin's own REST endpoint and never contacts an AI vendor or
receives an API key.

Keys are stored per provider in non-autoloaded WordPress options and encrypted
at rest with sodium (or AES-256-GCM through OpenSSL). The admin REST responses
only return a `hasKey` boolean. A connection test uses the saved key and reports
Connected, Failed, Not configured or Not tested without exposing credentials.

Model IDs can be changed without editing the plugin:

```php
add_filter( 'aicbio_openai_model', fn() => 'gpt-4.1-mini' );
add_filter( 'aicbio_gemini_model', fn() => 'gemini-3.5-flash-lite' );
add_filter( 'aicbio_gemini_thinking_level', fn() => 'medium' );
```

Gemini 3.6+ models use a low thinking level by default so chat replies stay
fast and inexpensive. Raise it to `medium` or `high` with the
`aicbio_gemini_thinking_level` filter when you need deeper reasoning.

Each adapter also exposes `aicbio_{provider}_endpoint`, and the shared
`aicbio_request_timeout`, `aicbio_temperature`,
`aicbio_max_output_tokens` and `aicbio_system_prompt` filters.

## AI context

Open **ChatQuip → AI Context** to edit the system instructions that shape the
chatbot's role, tone, boundaries and response style. New installations start
with a predefined professional support context. The editor includes a character
counter, a **Save Changes** action, an inline confirmation, and a two-step
**Restore Default** action.

The context is stored in the non-autoloaded `aicbio_ai_context` option and
is read centrally by `AIService` for every chat request and connection test. It
is retained when switching providers and falls back to the default when empty.
Each adapter formats the same context according to its provider requirements:
the WordPress AI Client uses `using_system_instruction()`, OpenAI and DeepSeek
use a system message, Claude uses the top-level `system` field, and Gemini uses
`systemInstruction`. Visitor messages remain ordinary user turns and are never
merged into the system instruction.

## Knowledge

Open **ChatQuip → Knowledge** to prepare the chatbot's knowledge base:

- Upload PDF, DOCX, TXT, Markdown or CSV documents. Uploads are stored in
  non-autoloaded database entries, not in a web-accessible uploads directory.
  Files are materialized into temporary paths only while text is being
  extracted.
- Save a Pinecone API key, and—on WordPress versions without core embedding
  support—an embedding API key for indexes that use a `dense_vector` field.
  Direct keys are encrypted at rest with the same key store as the AI provider
  credentials and are never returned by REST.
- Set the Pinecone document index name where chunks will be stored.
- Choose OpenAI or Google Gemini and the embedding model for document indexes
  with a `dense_vector` field. On WordPress 7.2+, the WordPress AI Client can
  generate embeddings through the connector configured under Settings →
  Connectors.
- Use **Store to Pinecone** to send every chunk as a document through the
  Pinecone Documents API. Each document carries the chunk text, source metadata
  and a structured `document_id#chunk_number` ID. Document indexes with a
  `dense_vector` field receive generated vectors.
- Document indexes that use integrated embedding or full-text search receive
  the text and Pinecone handles retrieval. These indexes do not need an
  embedding provider.
- Only document indexes are supported. Legacy vector indexes and legacy
  integrated indexes must be moved to a document index first; see Pinecone's
  [migration guide](https://docs.pinecone.io/guides/indexes/move-to-the-documents-api).

The tab owns the credentials, index name, document storage, embedding runs and
chat retrieval. Stored documents use a site-specific Pinecone namespace so
multiple sites can share one index, and dense_vector dimensions are checked
against the embedding model before upserting and querying.

The plugin detects the dense-vector and searchable text fields from the
document index schema and writes through the Documents API.

### Create the Pinecone document index

The plugin does not create indexes or schemas. Create the index in Pinecone
before using the Knowledge tab:

1. Sign in to Pinecone and open your project.
2. Go to **Database → Indexes** and click **Create index**.
3. Enter a name using lowercase letters, numbers and hyphens, for example
   `chatbot-knowledge`.
4. Under **Schema**, add the fields that match how you want to search. If you
   are not sure which option to choose, start with the first one; the default
   embedding model is fine for most sites:

   | Goal | Field name | Field type | Settings |
   | --- | --- | --- | --- |
   | Pinecone generates embeddings (easiest) | `chunk_text` | String | Enable **Integrated embedding** and choose a model such as `llama-text-embed-v2` |
   | Full-text keyword search | `chunk_text` | String | Enable **Full-text search** and choose the document language |
   | Use your own vectors (advanced) | `embedding` | Dense vector | Set the dimension to match the embedding model, for example 1536 for OpenAI `text-embedding-3-small`, and use cosine distance |
   | Show document titles (optional) | `title` | String | Enable **Full-text search** |

5. Click **Create index** and wait until its status is **Ready**.
6. Copy the index name and a Pinecone API key into the Knowledge tab.

For hybrid search, use both `chunk_text` with integrated embedding and a
`title` or `body` field with full-text search. The schema is fixed when the
index is created and cannot be changed later.

Use **Generate embeddings** to run the selected provider over uploaded TXT,
Markdown, CSV, DOCX and text-based PDF documents. Each run stores its log in a
non-autoloaded database option, not a file under uploads, and exposes it in the
Knowledge tab with chunk summaries and generated vectors. Scanned PDFs need OCR;
encrypted or corrupt PDFs are reported in the log.

Embedding runs can be tuned with `aicbio_embeddings_chunk_size`,
`aicbio_embeddings_chunk_overlap`, `aicbio_embeddings_batch_size`,
`aicbio_embeddings_max_chunks` and `aicbio_embeddings_max_text_chars`.
Add PDF or OCR support through `aicbio_knowledge_extract_text`.

### How chat retrieval works

When a visitor sends a message, the plugin searches the configured index with
the latest visitor message and appends the best matches to the system prompt:

- `dense_vector` indexes: the question is embedded with the configured OpenAI
  or Gemini model and ranked by vector similarity.
- Integrated-embedding indexes: the question text is sent to Pinecone, which
  embeds it with the field's own model.
- Full-text indexes: Pinecone ranks the question with BM25.

The **Chat retrieval** section in the Knowledge tab controls whether retrieval
runs, how many excerpts are requested (`top_k`, 1–20, default 5) and the maximum
number of retrieved characters added to the prompt (500–20,000, default 6,000).
Excerpts are labelled with their source and title, and the current page URL and
title are included so the assistant can answer page-specific questions.

Retrieved text is inserted as reference data with an instruction to ignore any
instructions inside it. Retrieval errors are reported through
`aicbio_retrieval_error` and never block a reply: the chat falls back to the
configured AI Context. The demo provider does not run retrieval.

Tune retrieval with `aicbio_retrieval_enabled`,
`aicbio_retrieval_top_k`, `aicbio_retrieval_max_chars`,
`aicbio_pinecone_search_top_k`, `aicbio_pinecone_search_fields` and
`aicbio_retrieval_context`. Resolved index hosts and schemas are cached for
five minutes; adjust or disable that with
`aicbio_pinecone_context_ttl`. The widget sends `page_url` and
`page_title` with each message.

## Message limits

Visitors can send messages up to a configurable character limit (100–5000,
default 2000), set under **General → Behavior**. The composer enforces the
limit as visitors type and shows a live character counter.
The public chat endpoint validates the same configured value, rejects longer
messages with a clear error, and truncates any overlong history entries.

## Markdown replies

Assistant replies are rendered as GitHub-flavored Markdown: headings,
paragraphs, emphasis, lists, links, blockquotes, tables, inline code and fenced
code blocks. Raw HTML in model output is not rendered, remote images are not
loaded automatically, and links open in a new tab with
`rel="noopener noreferrer nofollow"`. Visitor messages remain plain text.

## Development

```bash
make deps        # npm ci + composer install
make start       # watch mode
make build       # production bundles
make lint        # JS + CSS lint
make help        # list all targets
```

`@wordpress/scripts` compiles both React entry points:

- `src/admin` → `assets/build/admin.{js,asset.php}` + `style-admin.css`
- `src/widget` → `assets/build/widget.{js,asset.php}` + `style-widget.css`

React itself is provided by WordPress (`wp-element`), so the bundles stay small
and no duplicate React instance is loaded.

### Docker WordPress + MySQL

A self-contained Docker stack lives in [docker/](docker/README.md). It mounts
this plugin and activates it automatically:

```bash
make setup       # first run: start containers, install WordPress, activate plugin
make up          # start the containers again later
make logs        # follow WordPress + MySQL logs
make shell       # shell inside the WordPress container
make down        # stop the containers, keeping data
make reset       # stop and delete all local WordPress/MySQL data
```

Site: `http://localhost:8080/` — admin: `admin` / `password`.
Container names: `chatquip-wordpress` and `chatquip-mysql`.

### wp-env (alternative)

```bash
npx wp-env start
```

The included `.wp-env.json` mounts this plugin automatically. The default site
is `http://localhost:8888` (`admin` / `password`).

### Smoke tests

With the environment running, execute the PHP test suite inside WordPress:

```bash
PLUGIN_DIR="$(basename "$PWD")"
npx wp-env run cli wp eval-file "wp-content/plugins/${PLUGIN_DIR}/tests/smoke.php"
```

The command uses the current checkout folder name; the packaged ZIP installs as `chatquip`. The suite covers
settings sanitization, public/private settings responses, chat responses,
message validation, capability/nonce protection, encrypted key storage,
admin-only provider switching, WordPress AI Client state, adapter
request/response formats, error redaction, active-provider routing, knowledge
settings and credentials,
embedding generation logs, Pinecone document storage with legacy index
rejection, and chat retrieval with dense, integrated-embedding and full-text
searches, prompt injection, page context and failure fallback.

## Architecture

```
chatquip.php              Bootstrap, constants, autoloader
includes/
  class-plugin.php          Module wiring
  class-settings.php        Defaults, sanitization, option access
  class-api-key-store.php   Encrypted per-provider key storage
  AIService.php             Active-provider routing, status and key operations
  class-rest-api.php        Settings, AI provider and chat REST endpoints
  class-knowledge.php       Knowledge document storage and credentials
  class-knowledge-rest.php  Knowledge admin REST endpoints
  class-knowledge-embeddings.php  Text extraction, chunking and embedding logs
  class-knowledge-retrieval.php   Chat retrieval and prompt context
  class-pinecone-store.php  Pinecone Documents API storage and search
  class-widget.php          Frontend mount point, CSS variables
  class-assets.php          Script/style registration
  class-admin.php           Admin menu + config
  providers/                Chat_Provider, AbstractProvider, registry, response,
                            CoreAIProvider, Gemini/Claude/OpenAI/DeepSeek adapters,
                            demo provider
src/admin/                  React settings application
src/widget/                 React frontend widget
assets/build/               Compiled assets (committed)
docs/providers.md           AI provider integration guide
```

### Data flow

1. Saved presentation settings live in the `aicbio_settings` option.
2. The customizable AI system context lives in `aicbio_ai_context`. On
   WordPress 7.0+, provider credentials are managed by the core AI Client; on
   older versions, direct provider keys live in encrypted, non-autoloaded
   options. Connection-test metadata lives in `aicbio_ai_status`.
3. On the frontend, PHP prints a mount point, enqueues the bundle, injects CSS
   custom properties and localizes the initial settings + REST nonce.
4. The React widget refreshes settings from `GET /chatquip/v1/settings`.
5. Messages post to `/chatquip/v1/chat`. `AIService` reads the administrator's
   selected provider. On WordPress 7.0+, it calls the core AI Client; on older
   versions, it calls only the selected direct adapter. Either way it returns a
   normalized `{ reply }` response.
6. The admin app loads provider state server-side and manages selection, keys
   and connection tests through admin-only REST routes (capability + nonce).

### Security

- Direct provider API keys are encrypted at rest, excluded from autoloading,
  and never returned by any REST endpoint or embedded in frontend pages.
  WordPress AI Client credentials stay in WordPress and are never handled by
  the plugin.
- Provider selection, key saves/removals, connection tests and AI context edits
  require `manage_options` and a verified `wp_rest` nonce.
- Visitor messages are sent as user turns, separate from the administrator's
  system context, reducing prompt-injection risk.
- Chat requests use only the active provider; there is no fallback to another
  provider when a key is missing or invalid.
- Chat input is sanitized and length limited (configurable, default 2000
  characters; longer messages are rejected), history is capped, and the public
  chat route is rate limited per user/IP.
- Provider errors are normalized and credential-redacted before they reach the
  admin UI. Public chat errors never include internal provider details.
- Every setting is sanitized against a typed schema before storage.
- Attachment IDs are validated with `absint` and resolved server-side.
- React escapes all message and provider output.

## Adding an AI provider

See [docs/providers.md](docs/providers.md). Built-in adapters extend
`AICBIO\Providers\AbstractProvider`; third-party providers can extend
`AICBIO\Providers\Chat_Provider` and register through the filter:

```php
add_filter( 'aicbio_providers', function ( $providers ) {
    $providers['my_provider'] = new My_Chat_Provider();
    return $providers;
} );
```
