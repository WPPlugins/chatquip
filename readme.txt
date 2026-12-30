=== ChatQuip – AI Website Assistant ===
Contributors: srsean19
Tags: chatbot, ai, chat, live chat, react
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.10.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A customizable, React-powered chatbot widget with a live-preview settings screen.

== Description ==

ChatQuip adds a floating AI assistant to your WordPress site and gives administrators a dedicated settings screen to customize it.

**Frontend**

* Floating launcher with smooth open and close animations.
* Responsive chat window with message bubbles, typing indicator and auto-growing composer.
* Configurable per-message character limit with a live character counter.
* Assistant replies rendered as safe GitHub-flavored Markdown, including lists, tables, links and code blocks.
* Bot and visitor avatars from the WordPress Media Library.
* Fully themed through the colors, radius and position saved in the admin.

**Admin**

* Dedicated settings screen built with React.
* Live preview that updates as you edit.
* General, AI Context, AI Provider, Knowledge, Appearance, Avatars and Advanced tabs.
* AI Context editor with default instructions, character counter, Save Changes and Restore Default.
* Knowledge tab for uploading documents, choosing a Pinecone document index, and saving encrypted Pinecone and embedding credentials.
* Store uploaded documents and embedding logs in non-autoloaded database entries instead of a web-accessible uploads directory.
* Generate embeddings for uploaded TXT, Markdown, CSV, DOCX and text-based PDF documents with an inspectable run log.
* Store chunks as documents in Pinecone document indexes, with source text and document metadata. Dense_vector indexes receive generated vectors.
* Store text-only documents in Pinecone document indexes that use integrated embedding or full-text search, without an embedding key.
* Chat retrieval searches the configured Pinecone index for every message and adds the best matching excerpts to the AI prompt.
* Support dense_vector, integrated-embedding and full-text retrieval, with a configurable toggle, excerpt count and character budget.
* Include the current page URL and title so the assistant can answer page-specific questions.
* Configurable visitor message character limit (100–5000, default 2000).
* Choose Google Gemini, Anthropic Claude, OpenAI or DeepSeek.
* Show/hide and save a direct-provider API key, test the connection, and see Connected, Failed or Not configured status; or use the WordPress AI Client configured under Settings → Connectors.
* Switching providers takes effect immediately and preserves previously saved keys.
* WordPress Media Library integration for avatar uploads.
* Settings stored in a WordPress option and served through the REST API.

**AI integrations**

The React widget only talks to the plugin REST endpoint, never directly to a provider. On WordPress 7.0 and later, ChatQuip uses the WordPress AI Client and the provider configured under **Settings → Connectors**. This is the recommended setup: WordPress manages the provider connection and credentials, and ChatQuip does not store an API key.

On WordPress 6.6–6.9, or when a direct adapter is selected, the plugin uses its built-in server-side adapters:

* Google Gemini (`gemini`)
* Anthropic Claude (`claude`)
* OpenAI (`openai`)
* DeepSeek (`deepseek`)
* Demo provider with configurable canned replies

Direct provider keys are encrypted at rest with sodium or AES-256-GCM, stored in non-autoloaded options, and never included in frontend pages or REST responses. Only the selected provider handles chatbot requests; there is no fallback to an inactive provider.

Additional adapters can extend `AICBIO\Providers\AbstractProvider` and register through `aicbio_providers` without rewriting the chatbot. The WordPress AI Client adapter is `AICBIO\Providers\CoreAIProvider`. See `docs/providers.md` in the plugin for a complete example.

== External services ==

ChatQuip does not contact the plugin author's servers and does not collect telemetry. The built-in demo provider works without any external service. ChatQuip is an independent plugin and is not affiliated with or endorsed by WordPress, Automattic, Google, Anthropic, OpenAI, DeepSeek, or Pinecone.

On WordPress 7.0 and later, AI requests are routed through the WordPress AI Client to the provider configured under **Settings → Connectors**. On older versions, or when a direct adapter is selected, ChatQuip sends the request directly to the selected provider using the saved API key. In both cases, the visitor's message, recent conversation, the site's AI Context, the current page URL/title and (when retrieval is enabled) knowledge excerpts are sent to the selected AI provider. The provider's terms and privacy policy apply.

Live AI replies are optional and only requested after an administrator configures a provider. With the WordPress AI Client, configure the connector under **Settings → Connectors** and select **WordPress AI Client** under **ChatQuip → AI Provider**. With a direct adapter, save its API key under **ChatQuip → AI Provider**. The plugin sends the message, recent conversation, the site's AI Context, and (when chat retrieval is enabled) the current page URL/title and matching knowledge excerpts to the selected provider:

* Google Gemini — https://ai.google.dev/ — [Terms](https://ai.google.dev/gemini-api/terms) / [Privacy](https://policies.google.com/privacy)
* Anthropic Claude — https://www.anthropic.com/ — [Commercial terms](https://www.anthropic.com/legal/commercial-terms) / [Privacy](https://www.anthropic.com/legal/privacy)
* OpenAI — https://openai.com/ — [Business terms](https://openai.com/policies/business-terms/) / [Privacy](https://openai.com/policies/privacy-policy/)
* DeepSeek — https://www.deepseek.com/ — [Platform terms](https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html) / [Privacy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)

The optional Knowledge feature uses Pinecone to store and search documents. Depending on the index type, uploaded document text and/or generated vectors are sent to the configured embedding provider (OpenAI or Google Gemini) and/or to Pinecone. On WordPress 7.2 and later, embeddings can be generated through the WordPress AI Client; on older versions, the plugin uses the selected OpenAI or Google Gemini embedding key. Pinecone also receives the site URL, source filename, chunk index, provider and model as document metadata. On a chat request with retrieval enabled, the visitor's message is sent to the embedding provider (for dense-vector indexes) and/or to Pinecone for search.

* Pinecone — https://www.pinecone.io/ — [Terms](https://www.pinecone.io/terms/) / [Privacy](https://www.pinecone.io/privacy/)

No external service is contacted until an administrator configures it. Direct provider API keys are encrypted at rest and never exposed to the browser. WordPress AI Client credentials are managed by WordPress under Settings → Connectors. Documents already stored in Pinecone remain in the site owner's Pinecone account after the plugin is uninstalled; delete them there if they are no longer needed.

== Installation ==

1. Upload the `chatquip` folder to `/wp-content/plugins/`, or install the ZIP from Plugins → Add New → Upload Plugin.
2. Activate the plugin.
3. Open **ChatQuip** in the admin menu.
4. On WordPress 7.0+, configure a provider under **Settings → Connectors**, then open the **AI Provider** tab, choose **WordPress AI Client** and click **Test connection**. On older versions, choose a direct provider, save its API key and click **Test connection**.
5. Adjust the appearance and content, then save.

No build step is required for installation. The compiled React assets are included in `assets/build`.

== Source code ==

The compiled React files in `assets/build` are generated from the unminified source in `src/` with `npm install && npm run build` (`@wordpress/scripts`). `package.json` and `webpack.config.js` are included. The bundled PDF text extractor is `smalot/pdfparser` (LGPL-3.0); see `vendor/smalot/pdfparser/LICENSE.txt`. `composer.json` and `composer.lock` are included.

== Frequently Asked Questions ==

= Does the chatbot answer questions without an AI provider? =

The built-in demo provider returns configurable canned replies. It lets you test the complete interface and REST flow. On WordPress 7.0+, configure a provider under **Settings → Connectors** and select **WordPress AI Client** under **AI Provider**. On older versions, select Gemini, Claude, OpenAI or DeepSeek and save its API key.

= Where are API keys stored? =

With the WordPress AI Client on WordPress 7.0+, provider credentials are managed by WordPress under **Settings → Connectors** and are never stored by ChatQuip. With a direct adapter, each provider key is stored in a separate non-autoloaded WordPress option (`aicbio_api_key_{provider}`). Direct keys are encrypted with sodium or AES-256-GCM, with the secret derived from the site's WordPress salts. Keys are never returned to the browser; the admin app only receives a boolean indicating whether a key is saved. Uninstalling the plugin removes the direct keys.

= Where are uploaded documents and logs stored? =

Uploaded documents and embedding logs are stored in non-autoloaded WordPress database entries. They are not written to the uploads directory. Documents are materialized into temporary files only while text is being extracted, and those temporary files are deleted after use.

= Do I need to create the Pinecone index and schema myself? =

Yes. The plugin does not create Pinecone indexes. Sign in to Pinecone, open **Database → Indexes**, click **Create index**, and add a document schema. If you are not sure which option to choose, start with integrated embedding; the default model is fine for most sites:

* To let Pinecone generate embeddings (easiest), add a String field named `chunk_text` and enable Integrated embedding.
* For keyword search, add a String field named `chunk_text` and enable Full-text search.
* To use your own vectors (advanced), add a Dense vector field named `embedding` with the dimension matching your embedding model and cosine distance.
* Optionally add a String field named `title` with Full-text search for document titles.

Click Create index, wait for the status to become Ready, then copy the index name and Pinecone API key into the Knowledge tab. The schema is fixed when the index is created. Legacy vector and Records API indexes are not supported. For hybrid search, combine `chunk_text` integrated embedding with a `title` or `body` full-text field.

= Does the chatbot use my uploaded documents? =

Yes, when **Chat retrieval** is enabled in the Knowledge tab. For each visitor message the plugin searches the configured Pinecone index and adds the best matching excerpts to the AI prompt. Dense_vector indexes embed the question with the configured OpenAI or Gemini model; on WordPress 7.2+ the WordPress AI Client can generate that embedding instead. Integrated-embedding indexes let Pinecone embed the question text; full-text indexes use BM25 ranking. The current page URL and title are included as well.

The number of excerpts (1–20, default 5) and the maximum retrieved characters (500–20,000, default 6,000) are configurable. Retrieved text is treated as reference data, not instructions. If Pinecone or the embedding provider is unavailable, the chatbot still replies using the configured AI Context.

= What happens when I switch providers? =

The selected provider becomes active immediately and handles every chatbot message. On WordPress 7.0+, choosing **WordPress AI Client** uses the site's connector configuration; direct provider keys are kept, so you can switch back without re-entering them. Inactive providers are not called.

= Are visitors able to change provider settings? =

No. Provider selection, API key saves/removals and connection tests require the `manage_options` capability and a valid REST nonce. WordPress AI Client connectors are managed by WordPress under **Settings → Connectors**, also restricted to administrators. The public chat endpoint only accepts messages and is rate limited per visitor.

= Can I limit how long visitor messages can be? =

Yes. Open **General → Behavior** and set the **Message character limit** between 100 and 5000 characters (default 2000). The composer enforces the limit and shows a live character counter, and the public chat endpoint rejects longer messages.

= Can I customize the chatbot without editing code? =

Yes. Colors, position, radius, dimensions, name, welcome message, placeholder, avatars, typing indicator, auto-open delay, mobile visibility and all provider settings are editable in the admin.

= Does it work with caching plugins? =

Yes. The initial settings are embedded on page render, and the widget refreshes them from the REST API when it mounts. Saved changes appear without purging page caches. Provider selection is read server-side on every chat request.

= Is the chat endpoint secure? =

Settings and provider writes require the `manage_options` capability and a valid REST nonce. The public chat endpoint validates and length-limits input and is rate limited per visitor. Provider output is rendered as text by React, never as HTML. Direct provider API keys and authorization headers are never logged or exposed; WordPress AI Client credentials stay in WordPress.

== Screenshots ==

1. Frontend chat widget.
2. Admin settings with live preview.

== Changelog ==

= 1.10.3 =
* Fix PHP 8.0 and 8.1 compatibility by replacing PHP 8.2-only `true` return types with `bool`.
* Keep the development test suite out of the installable plugin ZIP.

= 1.10.2 =
* Store uploaded documents and embedding logs in non-autoloaded database entries instead of web-accessible uploads files.
* Materialize documents into temporary files only while text is being extracted.
* Keep the legacy uploads cleanup for files created by older versions.

= 1.10.1 =
* Remove the redundant `load_plugin_textdomain()` call. WordPress loads plugin translations automatically.

= 1.10.0 =
* Use the WordPress AI Client on WordPress 7.0+ and the provider configured under Settings → Connectors.
* Keep the direct provider adapters as a compatibility fallback for WordPress 6.6–6.9.
* Use the WordPress AI Client for Knowledge embeddings when available on WordPress 7.2+.

= 1.9.3 =
* Remove the WordPress.org directory icons from the plugin ZIP. They are uploaded separately through SVN after approval.

= 1.9.2 =
* Rename the plugin to ChatQuip – AI Website Assistant.
* Update the text domain, REST namespace and admin page slug to `chatquip`.

= 1.9.0 =
* Search the configured Pinecone document index on every chat message.
* Support dense_vector, integrated-embedding and full-text retrieval.
* Append the best matching excerpts and the current page URL/title to the system prompt.
* Add a retrieval toggle, excerpt count and character budget to the Knowledge tab.
* Keep replying without knowledge excerpts when retrieval fails.

= 1.8.0 =
* Store knowledge chunks as documents through the Pinecone Documents API only.
* Detect dense_vector and searchable string fields from the document index schema.
* Support document indexes that use integrated embedding or full-text search without an embedding API key.
* Reject legacy vector and Records API indexes with a migration message.
* Use structured document_id#chunk_number IDs and aicbio_* metadata for linking chunks.
* Show the detected document schema, vector field and text field in the store result.

= 1.7.0 =
* Add a Store to Pinecone action that generates embeddings and upserts them into the configured index.
* Store chunk text, source document, chunk index, site, provider and model as Pinecone metadata.
* Resolve the index host from Pinecone and check its dimensions before upserting.
* Use a site-specific Pinecone namespace.

= 1.6.0 =
* Add a Generate embeddings action for uploaded TXT, Markdown, CSV, DOCX and text-based PDF documents.
* Extract PDF text with the bundled PDF parser; scanned PDFs report that OCR is required.
* Write an inspectable embedding log with chunk summaries and generated vectors.
* Add a View log action in the Knowledge tab.

= 1.5.0 =
* Add a Knowledge admin tab for uploading documents and saving Pinecone and embedding credentials.
* Add a Pinecone index name field for choosing where document vectors are stored.
* Store uploaded documents in a protected uploads directory with random filenames.
* Store Pinecone and embedding API keys encrypted at rest and expose only boolean status.
* Add OpenAI and Google Gemini embedding provider and model selection.

= 1.4.0 =
* Add a configurable visitor message character limit (100–5000, default 2000).
* Show a live character counter in the composer.
* Enforce the configured limit in the public chat endpoint instead of silently truncating messages.
* Keep history truncation as a server-side safeguard.

= 1.3.0 =
* Add a dedicated AI Context editor with default instructions, character counter, Save Changes and Restore Default.
* Store the context centrally and apply it to every provider as a system instruction.
* Preserve the same context when switching providers and fall back to the default when empty.
* Keep visitor messages separate from system context.

= 1.2.0 =
* Render assistant replies as GitHub-flavored Markdown with styled lists, tables, links, blockquotes and code blocks.
* Raw HTML is not rendered, remote images are not auto-loaded, and links open safely in a new tab.

= 1.1.0 =
* Added server-side integrations for Google Gemini, Anthropic Claude, OpenAI and DeepSeek.
* Uses the current `gemini-3.8-flash` model and a low Gemini thinking level for fast chat replies.
* Added the AI Provider admin tab with provider cards, API key visibility toggle, save/remove key, connection testing and status indicators.
* Added encrypted per-provider key storage in non-autoloaded options.
* Added `AIService` active-provider routing and provider adapter classes.
* Added admin-only REST routes for provider selection, key management and connection tests.
* Chat requests now return a standardized reply without exposing the provider.
* Added adapter request/response tests and key redaction checks.

= 1.0.0 =
* Initial release.
* React widget and React settings application.
* REST API for settings and chat.
* Provider abstraction with a built-in demo provider.
* Media Library avatar pickers with preview and removal.
* Live admin preview.

== Upgrade Notice ==

= 1.10.3 =
Fixes activation on PHP 8.0 and 8.1. The plugin now uses return types supported by its declared PHP minimum.

= 1.10.2 =
Moves knowledge documents and embedding logs into the database instead of web-accessible uploads files.

= 1.10.1 =
Removes the redundant `load_plugin_textdomain()` call.

= 1.10.0 =
Adds WordPress AI Client support. On WordPress 7.0+, configure your provider under Settings → Connectors; older versions keep the direct provider adapters.

= 1.9.3 =
Moves the WordPress.org directory icons out of the plugin ZIP.

= 1.9.2 =
Renamed to ChatQuip – AI Website Assistant and updated the plugin slug, text domain and REST namespace.

= 1.9.0 =
Adds chat retrieval: each message searches the configured Pinecone index and adds matching document excerpts plus the current page to the AI prompt.

= 1.8.0 =
Adds document-only Pinecone storage with dense vectors, integrated embedding and full-text search, plus migration guidance for legacy indexes.

= 1.7.0 =
Adds a Store to Pinecone action for pushing generated document vectors into the configured index.

= 1.6.0 =
Adds embedding generation for uploaded documents with an inspectable log in the Knowledge tab.

= 1.5.0 =
Adds a Knowledge tab for uploaded documents, Pinecone index and credentials, and OpenAI or Google Gemini embedding configuration.

= 1.4.0 =
Adds a configurable visitor message character limit with a composer counter and server-side enforcement.

= 1.3.0 =
Adds a centralized AI Context editor for customizing chatbot role, tone and behavior across every provider.

= 1.2.0 =
Assistant replies now render as safe Markdown with styled code blocks, tables, lists and links.

= 1.1.0 =
Adds built-in Gemini, Claude, OpenAI and DeepSeek integrations with secure key storage and connection testing.
