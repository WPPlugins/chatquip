<?php
/**
 * REST API endpoints.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's REST routes.
 */
final class Rest_Api {

	/**
	 * REST namespace.
	 */
	private const NAMESPACE = 'chatquip/v1';

	/**
	 * Hook registration.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai-provider',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'select_ai_provider' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
				'args'                => array(
					'provider' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai-provider/key',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_ai_key' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
					'args'                => array(
						'provider' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'api_key'  => array(
							'required' => true,
							'type'     => 'string',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_ai_key' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
					'args'                => array(
						'provider' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai-provider/test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_ai_connection' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
				'args'                => array(
					'provider' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai-context',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_ai_context' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
				'args'                => array(
					'context' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai-context/reset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset_ai_context' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/chat',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'chat' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'message' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'history' => array(
						'required' => false,
						'type'     => 'array',
						'default'  => array(),
					),
					'page_url' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( $this, 'sanitize_page_url' ),
					),
					'page_title' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( $this, 'sanitize_page_title' ),
					),
				),
			)
		);
	}

	/**
	 * Public settings used by the frontend widget.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings(): \WP_REST_Response {
		return rest_ensure_response( Settings::get_public() );
	}

	/**
	 * Persist settings from the admin application.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_settings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$input = $request->get_json_params();

		if ( ! is_array( $input ) ) {
			return new \WP_Error(
				'aicbio_invalid_payload',
				__( 'Invalid settings payload.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		Settings::update( $input );

		return rest_ensure_response( Settings::get_for_admin() );
	}

	/**
	 * Save custom AI context.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_ai_context( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$service = AIService::instance();
		$result  = $service->save_context( (string) $request->get_param( 'context' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $service->get_context_state() );
	}

	/**
	 * Restore the predefined AI context.
	 *
	 * @return \WP_REST_Response
	 */
	public function reset_ai_context(): \WP_REST_Response {
		$service = AIService::instance();
		$service->restore_default_context();

		return rest_ensure_response( $service->get_context_state() );
	}

	/**
	 * Handle a chat message.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function chat( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$rate_check = $this->check_rate_limit();

		if ( is_wp_error( $rate_check ) ) {
			return $rate_check;
		}

		$message    = trim( (string) $request->get_param( 'message' ) );
		$validation = $this->validate_message( $message );

		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$history  = $request->get_param( 'history' );
		$limit    = $this->get_message_limit();
		$messages = array();

		if ( is_array( $history ) ) {
			foreach ( array_slice( $history, -20 ) as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}

				$role = isset( $entry['role'] ) && in_array( $entry['role'], array( 'user', 'assistant' ), true )
					? $entry['role']
					: 'user';

				$content = isset( $entry['content'] ) && is_string( $entry['content'] )
					? trim( sanitize_textarea_field( $entry['content'] ) )
					: '';

				if ( '' === $content ) {
					continue;
				}

				$messages[] = array(
					'role'    => $role,
					'content' => $this->limit_text( $content, $limit ),
				);
			}
		}

		$messages[] = array(
			'role'    => 'user',
			'content' => $this->limit_text( $message, $limit ),
		);

		$service  = AIService::instance();
		$response = $service->chat(
			$messages,
			array(
				'settings' => Settings::get(),
				'request'  => $request,
				'page'     => array(
					'url'   => (string) $request->get_param( 'page_url' ),
					'title' => (string) $request->get_param( 'page_title' ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$not_configured = in_array(
				$response->get_error_code(),
				array( 'aicbio_no_provider', 'aicbio_not_configured' ),
				true
			);

			return new \WP_Error(
				'aicbio_provider_error',
				$not_configured
					? $response->get_error_message()
					: __( 'The assistant could not answer right now. Please try again.', 'chatquip' ),
				array( 'status' => $not_configured ? 503 : 502 )
			);
		}

		// The widget receives a standardized response and does not need to know
		// which provider generated it.
		$data = array( 'reply' => $response->get_reply() );

		/**
		 * Filter the data returned to the chat widget.
		 *
		 * @param array                    $data     Response data.
		 * @param Providers\Chat_Response $response Provider response.
		 * @param Providers\Chat_Provider|null $provider Active provider.
		 */
		$data = apply_filters( 'aicbio_chat_response', $data, $response, $service->get_active_provider() );

		return rest_ensure_response( $data );
	}

	/**
	 * Change the active AI provider.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function select_ai_provider( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$service = AIService::instance();
		$result  = $service->select_provider( (string) $request->get_param( 'provider' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $service->get_admin_state() );
	}

	/**
	 * Store an API key for a provider.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_ai_key( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = AIService::instance()->save_api_key(
			(string) $request->get_param( 'provider' ),
			$request->get_param( 'api_key' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Remove a provider API key.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_ai_key( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = AIService::instance()->remove_api_key( (string) $request->get_param( 'provider' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Test a provider connection using the saved key.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test_ai_connection( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = AIService::instance()->test_connection( (string) $request->get_param( 'provider' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}


	/**
	 * Validate the message parameter.
	 *
	 * @param mixed $value Raw value.
	 * @return bool|\WP_Error
	 */
	public function validate_message( mixed $value ): bool|\WP_Error {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return new \WP_Error(
				'aicbio_empty_message',
				__( 'Please enter a message.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$text   = trim( $value );
		$limit  = $this->get_message_limit();
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		if ( $length > $limit ) {
			return new \WP_Error(
				'aicbio_message_too_long',
				sprintf(
					/* translators: %s: maximum number of characters per message. */
					__( 'Messages are limited to %s characters. Please shorten your message.', 'chatquip' ),
					number_format_i18n( $limit )
				),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Sanitize the optional page URL sent by the widget.
	 *
	 * @param mixed $value Raw URL.
	 */
	public function sanitize_page_url( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );

		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}

		$url = wp_http_validate_url( $url );

		if ( false === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$clean = $parts['scheme'] . '://' . $parts['host'];

		if ( ! empty( $parts['port'] ) ) {
			$clean .= ':' . (int) $parts['port'];
		}

		$clean .= isset( $parts['path'] ) && is_string( $parts['path'] ) && '' !== $parts['path']
			? $parts['path']
			: '/';

		return $this->limit_text( $clean, 500 );
	}

	/**
	 * Sanitize the optional page title sent by the widget.
	 *
	 * @param mixed $value Raw title.
	 */
	public function sanitize_page_title( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return $this->limit_text( trim( sanitize_text_field( $value ) ), 200 );
	}

	/**
	 * Maximum message length configured for the chat widget.
	 */
	private function get_message_limit(): int {
		$settings = Settings::get();
		$limit    = (int) ( $settings['max_message_length'] ?? Settings::DEFAULT_MESSAGE_LENGTH );

		return max( 1, $limit );
	}

	/**
	 * Permission check for settings updates: capability + nonce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_manage_settings( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'aicbio_forbidden',
				__( 'You are not allowed to manage these settings.', 'chatquip' ),
				array( 'status' => 403 )
			);
		}

		$nonce = (string) $request->get_header( 'X-WP-Nonce' );

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'aicbio_bad_nonce',
				__( 'Security check failed. Please reload the page and try again.', 'chatquip' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Simple transient-based rate limiting for the public chat endpoint.
	 *
	 * @return bool|\WP_Error
	 */
	private function check_rate_limit(): bool|\WP_Error {
		$limit = (int) apply_filters( 'aicbio_rate_limit', 30 );

		if ( $limit <= 0 ) {
			return true;
		}

		$window = (int) apply_filters( 'aicbio_rate_limit_window', MINUTE_IN_SECONDS );

		if ( $window <= 0 ) {
			$window = MINUTE_IN_SECONDS;
		}

		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: 'unknown';

		$identity = is_user_logged_in()
			? 'user-' . get_current_user_id()
			: 'ip-' . $remote_addr;

		$key  = 'aicbio_rate_' . md5( $identity );
		$now  = time();
		$data = get_transient( $key );

		if ( ! is_array( $data ) || ( $now - (int) ( $data['start'] ?? 0 ) ) >= $window ) {
			$data = array(
				'start' => $now,
				'count' => 0,
			);
		}

		++$data['count'];

		if ( $data['count'] > $limit ) {
			return new \WP_Error(
				'aicbio_rate_limited',
				__( 'You are sending messages too quickly. Please wait a moment and try again.', 'chatquip' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $data, $window );

		return true;
	}

	/**
	 * Multibyte-safe truncation.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum length.
	 */
	private function limit_text( string $text, int $max ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}

		return substr( $text, 0, $max );
	}
}
