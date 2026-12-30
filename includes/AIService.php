<?php
/**
 * Central AI service.
 *
 * Resolves the administrator's active provider, routes chat requests to that
 * adapter only, and exposes non-sensitive provider state for the admin UI.
 *
 * @package AICBIO
 */

namespace AICBIO;

use AICBIO\Providers\AbstractProvider;
use AICBIO\Providers\Chat_Provider;
use AICBIO\Providers\CoreAIProvider;
use AICBIO\Providers\Chat_Response;
use AICBIO\Providers\Provider_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Facade for all AI provider operations.
 */
final class AIService {

	/**
	 * Option that stores last connection-test results. It never contains keys.
	 */
	private const STATUS_OPTION = 'aicbio_ai_status';

	/**
	 * Option that stores the administrator's AI context / system instructions.
	 */
	private const CONTEXT_OPTION = 'aicbio_ai_context';

	/**
	 * Maximum number of characters accepted for a custom context.
	 */
	public const MAX_CONTEXT_LENGTH = 10000;

	/**
	 * Built-in display order.
	 */
	private const BUILTIN_ORDER = array( 'wordpress-ai', 'gemini', 'claude', 'openai', 'deepseek', 'mock' );

	/**
	 * Singleton instance.
	 *
	 * @var AIService|null
	 */
	private static ?AIService $instance = null;

	/**
	 * Get the service instance.
	 */
	public static function instance(): AIService {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * The predefined AI context used on first install and after a reset.
	 */
	public static function default_context(): string {
		return <<<'CONTEXT'
			You are ChatQuip, a helpful, professional, and friendly AI assistant for this website.

			Your responsibilities:
			- Help website visitors by answering their questions.
			- Provide accurate, clear, and relevant information.
			- Keep responses concise while providing enough detail to be useful.
			- Maintain a friendly, professional, and respectful tone.
			- Ask clarifying questions when a visitor's request is unclear.
			- If you do not know the answer, clearly acknowledge that instead of making up information.
			- Never fabricate facts, website information, prices, policies, or services.
			- Stay focused on the purpose and content of the website.
			- Follow the website owner's configured instructions and communication preferences.

			Always prioritize helpfulness, accuracy, and a good user experience.
			CONTEXT;
	}

	/**
	 * Initialize the default context when the plugin is activated.
	 */
	public static function install_default_context(): void {
		if ( false === get_option( self::CONTEXT_OPTION, false ) ) {
			add_option( self::CONTEXT_OPTION, self::default_context(), '', 'no' );
		}
	}

	/**
	 * The effective AI context: the saved custom value or the default.
	 */
	public function get_context(): string {
		$stored = get_option( self::CONTEXT_OPTION, '' );
		$stored = is_string( $stored ) ? trim( $stored ) : '';

		return '' !== $stored ? $stored : self::default_context();
	}

	/**
	 * Save a custom AI context. An empty value falls back to the default.
	 *
	 * @param string $context Raw context.
	 * @return string|\WP_Error The effective context.
	 */
	public function save_context( string $context ): string|\WP_Error {
		$clean = trim( sanitize_textarea_field( $context ) );

		if ( $this->context_length( $clean ) > self::MAX_CONTEXT_LENGTH ) {
			return new \WP_Error(
				'aicbio_context_too_long',
				sprintf(
					/* translators: %s: maximum number of characters. */
					__( 'The AI context cannot exceed %s characters.', 'chatquip' ),
					number_format_i18n( self::MAX_CONTEXT_LENGTH )
				),
				array( 'status' => 400 )
			);
		}

		$this->save_context_option( $clean );

		return $this->get_context();
	}

	/**
	 * Replace the custom context with the predefined default.
	 */
	public function restore_default_context(): string {
		$this->save_context_option( self::default_context() );

		return self::default_context();
	}

	/**
	 * Non-sensitive AI context state for the admin application.
	 *
	 * @return array<string, mixed>
	 */
	public function get_context_state(): array {
		$context = $this->get_context();
		$default = self::default_context();

		return array(
			'context'        => $context,
			'defaultContext' => $default,
			'maxLength'      => self::MAX_CONTEXT_LENGTH,
			'isDefault'      => $context === $default,
		);
	}

	/**
	 * Write the context option without autoloading it.
	 *
	 * @param string $context Context value.
	 */
	private function save_context_option( string $context ): void {
		if ( false === get_option( self::CONTEXT_OPTION, false ) ) {
			add_option( self::CONTEXT_OPTION, $context, '', 'no' );
		} else {
			update_option( self::CONTEXT_OPTION, $context, false );
		}

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( self::CONTEXT_OPTION => 'off' ) );
		}
	}

	/**
	 * Multibyte-safe context length.
	 *
	 * @param string $context Context text.
	 */
	private function context_length( string $context ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $context ) : strlen( $context );
	}

	/**
	 * Provider registry.
	 */
	private function registry(): Provider_Registry {
		return Provider_Registry::instance();
	}

	/**
	 * The provider ID selected by the administrator.
	 */
	public function get_active_id(): string {
		$settings = Settings::get();
		$provider = sanitize_key( (string) ( $settings['provider'] ?? '' ) );

		if ( '' !== $provider && $this->registry()->get( $provider ) ) {
			return $provider;
		}

		if ( CoreAIProvider::is_site_configured() ) {
			return 'wordpress-ai';
		}

		return 'mock';
	}

	/**
	 * The active provider instance. There is no fallback to another provider.
	 */
	public function get_active_provider(): ?Chat_Provider {
		return $this->registry()->get( $this->get_active_id() );
	}

	/**
	 * Human-readable label for the active provider.
	 */
	public function get_active_label(): string {
		$provider = $this->get_active_provider();

		if ( $provider ) {
			return $provider->get_label();
		}

		return __( 'Unknown provider', 'chatquip' );
	}

	/**
	 * Send a conversation through the selected provider.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Conversation.
	 * @param array<string, mixed>                             $context  Extra context.
	 * @return Chat_Response|\WP_Error
	 */
	public function chat( array $messages, array $context = array() ): Chat_Response|\WP_Error {
		$provider = $this->get_active_provider();

		if ( ! $provider ) {
			return new \WP_Error(
				'aicbio_no_provider',
				__( 'The chatbot is not configured yet. Please contact the site administrator.', 'chatquip' ),
				array( 'status' => 503 )
			);
		}

		if ( ! isset( $context['settings'] ) || ! is_array( $context['settings'] ) ) {
			$context['settings'] = Settings::get();
		}

		$context['ai_context'] = $this->get_context();

		if ( 'mock' !== $this->get_active_id() && Knowledge_Retrieval::enabled( $context['settings'] ) ) {
			$query = '';

			for ( $index = count( $messages ) - 1; $index >= 0; --$index ) {
				if ( isset( $messages[ $index ]['role'], $messages[ $index ]['content'] ) && 'user' === $messages[ $index ]['role'] ) {
					$query = trim( (string) $messages[ $index ]['content'] );
					break;
				}
			}

			if ( '' !== $query ) {
				$page = isset( $context['page'] ) && is_array( $context['page'] )
					? $context['page']
					: array();

				$context['ai_context'] = Knowledge_Retrieval::augment( $context['ai_context'], $query, $page );
			}
		}

		return $provider->respond( $messages, $context );
	}

	/**
	 * Change the active provider. Saved provider keys are preserved.
	 *
	 * @param string $provider_id Provider ID.
	 * @return bool|\WP_Error
	 */
	public function select_provider( string $provider_id ): bool|\WP_Error {
		$provider_id = sanitize_key( $provider_id );
		$provider    = $this->registry()->get( $provider_id );

		if ( ! $provider ) {
			return new \WP_Error(
				'aicbio_invalid_provider',
				__( 'That AI provider is not available.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		Settings::update( array( 'provider' => $provider_id ) );

		return true;
	}

	/**
	 * Store a provider API key.
	 *
	 * @param string $provider_id Provider ID.
	 * @param mixed  $api_key     Raw key.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function save_api_key( string $provider_id, mixed $api_key ): array|\WP_Error {
		$provider_id = sanitize_key( $provider_id );
		$provider    = $this->registry()->get( $provider_id );

		if ( ! $provider || ! $provider instanceof AbstractProvider || ! Api_Key_Store::is_managed( $provider_id ) ) {
			return new \WP_Error(
				'aicbio_invalid_provider',
				__( 'This provider does not accept an API key.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$api_key = Api_Key_Store::normalize( $api_key );

		if ( strlen( $api_key ) < 8 ) {
			return new \WP_Error(
				'aicbio_invalid_api_key',
				__( 'Enter a valid API key.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		if ( ! Api_Key_Store::save( $provider_id, $api_key ) ) {
			return new \WP_Error(
				'aicbio_key_storage_failed',
				__( 'The API key could not be stored securely. Check that the sodium or OpenSSL PHP extension is available.', 'chatquip' ),
				array( 'status' => 500 )
			);
		}

		$this->set_status(
			$provider_id,
			'untested',
			__( 'API key saved. Test the connection to verify it.', 'chatquip' )
		);

		return $this->get_provider_state( $provider_id, $provider );
	}

	/**
	 * Remove a provider API key.
	 *
	 * @param string $provider_id Provider ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function remove_api_key( string $provider_id ): array|\WP_Error {
		$provider_id = sanitize_key( $provider_id );
		$provider    = $this->registry()->get( $provider_id );

		if ( ! $provider || ! $provider instanceof AbstractProvider || ! Api_Key_Store::is_managed( $provider_id ) ) {
			return new \WP_Error(
				'aicbio_invalid_provider',
				__( 'This provider does not accept an API key.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		Api_Key_Store::delete( $provider_id );
		$this->clear_status( $provider_id );

		return $this->get_provider_state( $provider_id, $provider );
	}

	/**
	 * Test the saved key for a provider with a lightweight request.
	 *
	 * @param string $provider_id Provider ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function test_connection( string $provider_id ): array|\WP_Error {
		$provider_id = sanitize_key( $provider_id );
		$provider    = $this->registry()->get( $provider_id );

		if ( ! $provider || ( ! $provider instanceof AbstractProvider && ! $provider instanceof CoreAIProvider ) ) {
			return new \WP_Error(
				'aicbio_invalid_provider',
				__( 'This AI provider cannot be tested from this screen.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		if ( $provider instanceof AbstractProvider && ! Api_Key_Store::has( $provider_id ) ) {
			return array(
				'provider' => $this->get_provider_state( $provider_id, $provider ),
				'success'  => false,
				'status'   => 'not_configured',
				'message'  => __( 'Save an API key before testing the connection.', 'chatquip' ),
			);
		}

		$response = $provider->respond(
			array(
				array(
					'role'    => 'user',
					'content' => 'Reply with the single word OK.',
				),
			),
			array(
				'test'       => true,
				'settings'   => Settings::get(),
				'ai_context' => $this->get_context(),
			)
		);

		$tested_at = time();

		if ( is_wp_error( $response ) ) {
			$status  = 'aicbio_not_configured' === $response->get_error_code() ? 'not_configured' : 'failed';
			$message = $response->get_error_message();

			$this->set_status( $provider_id, $status, $message, $tested_at );

			return array(
				'provider' => $this->get_provider_state( $provider_id, $provider ),
				'success'  => false,
				'status'   => $status,
				'message'  => $message,
			);
		}

		$meta    = $response->get_meta();
		$model   = (string) ( $meta['model'] ?? ( $provider instanceof AbstractProvider ? $provider->get_model() : __( 'Site default', 'chatquip' ) ) );
		$message = sprintf(
			/* translators: 1: AI provider name, 2: model ID. */
			__( 'Connection successful. %1$s responded using %2$s.', 'chatquip' ),
			$provider->get_label(),
			$model
		);

		$this->set_status( $provider_id, 'connected', $message, $tested_at );

		return array(
			'provider'  => $this->get_provider_state( $provider_id, $provider ),
			'success'   => true,
			'status'    => 'connected',
			'message'   => $message,
			'model'     => $model,
			'latencyMs' => (int) ( $meta['latency_ms'] ?? 0 ),
			'usage'     => array(
				'promptTokens'     => (int) ( $meta['usage']['prompt_tokens'] ?? 0 ),
				'completionTokens' => (int) ( $meta['usage']['completion_tokens'] ?? 0 ),
				'totalTokens'      => (int) ( $meta['usage']['total_tokens'] ?? 0 ),
			),
		);
	}

	/**
	 * Non-sensitive state for the admin application.
	 *
	 * Keys are never included, only a boolean indicating whether one is saved.
	 *
	 * @return array<string, mixed>
	 */
	public function get_admin_state(): array {
		$all  = $this->registry()->all();
		$ids  = self::BUILTIN_ORDER;

		foreach ( array_keys( $all ) as $id ) {
			if ( ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}

		$providers = array();

		foreach ( $ids as $id ) {
			if ( isset( $all[ $id ] ) ) {
				$providers[] = $this->get_provider_state( $id, $all[ $id ] );
			}
		}

		return array(
			'active'      => $this->get_active_id(),
			'activeLabel' => $this->get_active_label(),
			'providers'   => $providers,
		);
	}

	/**
	 * Non-sensitive state for one provider.
	 *
	 * @param string             $provider_id Provider ID.
	 * @param Chat_Provider|null $provider    Optional existing instance.
	 * @return array<string, mixed>
	 */
	public function get_provider_state( string $provider_id, ?Chat_Provider $provider = null ): array {
		$provider_id = sanitize_key( $provider_id );
		$provider    = $provider ?? $this->registry()->get( $provider_id );
		$core        = $provider instanceof CoreAIProvider;
		$managed     = $provider instanceof AbstractProvider && Api_Key_Store::is_managed( $provider_id );
		$status      = $this->get_provider_status( $provider_id, $provider );

		$description = __( 'This provider is managed by another plugin.', 'chatquip' );
		$docs_url    = '';
		$model       = '';

		if ( $core ) {
			$description = $provider->get_description();
			$docs_url    = $provider->get_docs_url();
			$model       = $provider->get_model();
		} elseif ( $provider instanceof AbstractProvider ) {
			$description = $provider->get_description();
			$docs_url    = $provider->get_docs_url();
			$model       = $provider->get_model();
		} elseif ( 'mock' === $provider_id ) {
			$description = __( 'Returns configurable canned replies. No external API requests are made.', 'chatquip' );
		}

		return array(
			'id'            => $provider_id,
			'label'         => $provider ? $provider->get_label() : $provider_id,
			'description'   => $description,
			'model'         => $model,
			'docsUrl'       => $docs_url,
			'core'          => $core,
			'managed'       => $managed,
			'hasKey'        => $managed ? Api_Key_Store::has( $provider_id ) : ( 'mock' === $provider_id || $core ),
			'status'        => $status['status'],
			'statusMessage' => $status['message'],
			'testedAt'      => $status['tested_at'],
		);
	}

	/**
	 * Status of one provider, derived from whether a key exists and its last test.
	 *
	 * @param string             $provider_id Provider ID.
	 * @param Chat_Provider|null $provider    Provider instance.
	 * @return array{status: string, message: string, tested_at: string}
	 */
	private function get_provider_status( string $provider_id, ?Chat_Provider $provider ): array {
		if ( 'mock' === $provider_id ) {
			return array(
				'status'    => 'demo',
				'message'   => __( 'No API key required.', 'chatquip' ),
				'tested_at' => '',
			);
		}

		if ( $provider instanceof CoreAIProvider ) {
			if ( $provider->is_configured() ) {
				return array(
					'status'    => 'connected',
					'message'   => __( 'The WordPress AI Client is ready and will use the provider configured under Settings → Connectors.', 'chatquip' ),
					'tested_at' => '',
				);
			}

			return array(
				'status'    => 'not_configured',
				'message'   => __( 'Configure an AI provider under Settings → Connectors to use the WordPress AI Client.', 'chatquip' ),
				'tested_at' => '',
			);
		}

		if ( ! $provider instanceof AbstractProvider || ! Api_Key_Store::is_managed( $provider_id ) ) {
			return array(
				'status'    => 'untested',
				'message'   => __( 'This provider manages its own configuration.', 'chatquip' ),
				'tested_at' => '',
			);
		}

		if ( ! Api_Key_Store::has( $provider_id ) ) {
			return array(
				'status'    => 'not_configured',
				'message'   => __( 'Enter an API key to activate this provider.', 'chatquip' ),
				'tested_at' => '',
			);
		}

		$stored = $this->statuses()[ $provider_id ] ?? array();
		$status = is_array( $stored ) ? (string) ( $stored['status'] ?? 'untested' ) : 'untested';

		if ( ! in_array( $status, array( 'connected', 'failed', 'untested' ), true ) ) {
			$status = 'untested';
		}

		$message = is_array( $stored ) && is_string( $stored['message'] ?? null )
			? (string) $stored['message']
			: __( 'API key saved. Test the connection to verify it.', 'chatquip' );

		$tested_at = is_array( $stored ) ? absint( $stored['tested_at'] ?? 0 ) : 0;

		return array(
			'status'    => $status,
			'message'   => $message,
			'tested_at' => $tested_at ? $this->format_date( $tested_at ) : '',
		);
	}

	/**
	 * Persist the last test result for a provider.
	 *
	 * @param string $provider_id Provider ID.
	 * @param string $status      untested|connected|failed|not_configured.
	 * @param string $message     Safe admin-facing message.
	 * @param int    $tested_at   Unix timestamp.
	 */
	private function set_status( string $provider_id, string $status, string $message, int $tested_at = 0 ): void {
		$statuses                 = $this->statuses();
		$statuses[ $provider_id ] = array(
			'status'    => sanitize_key( $status ),
			'message'   => $this->limit_text( wp_strip_all_tags( $message ), 300 ),
			'tested_at' => $tested_at,
		);

		$this->save_statuses( $statuses );
	}

	/**
	 * Remove the stored test result for a provider.
	 *
	 * @param string $provider_id Provider ID.
	 */
	private function clear_status( string $provider_id ): void {
		$statuses = $this->statuses();

		unset( $statuses[ $provider_id ] );

		if ( ! $statuses ) {
			delete_option( self::STATUS_OPTION );
			return;
		}

		$this->save_statuses( $statuses );
	}

	/**
	 * Read stored test results.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function statuses(): array {
		$stored = get_option( self::STATUS_OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Persist test results without autoloading them.
	 *
	 * @param array<string, mixed> $statuses Status map.
	 */
	private function save_statuses( array $statuses ): void {
		if ( false === get_option( self::STATUS_OPTION, false ) ) {
			add_option( self::STATUS_OPTION, $statuses, '', 'no' );
		} else {
			update_option( self::STATUS_OPTION, $statuses, false );
		}

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( self::STATUS_OPTION => 'off' ) );
		}
	}

	/**
	 * Format a timestamp using the site's date and time settings.
	 *
	 * @param int $timestamp Unix timestamp.
	 */
	private function format_date( int $timestamp ): string {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( $format, $timestamp );
		}

		return (string) date_i18n( $format, $timestamp );
	}

	/**
	 * Multibyte-safe truncation.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum characters.
	 */
	private function limit_text( string $text, int $max ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}

		return substr( $text, 0, $max );
	}
}
