<?php
/**
 * Shared HTTP, message and error handling for hosted AI providers.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

use AICBIO\AIService;
use AICBIO\Api_Key_Store;
use AICBIO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for provider adapters that call a remote HTTP API.
 *
 * Subclasses only describe the provider-specific endpoint, request payload and
 * response shape. Authentication, timeouts, transport errors, conversation
 * normalization and error redaction live here so behaviour stays consistent.
 */
abstract class AbstractProvider extends Chat_Provider {

	/**
	 * Remote API endpoint for this provider.
	 */
	abstract protected function endpoint(): string;

	/**
	 * Build the JSON request body.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Normalized conversation.
	 * @param array<string, mixed>                             $context  Request context.
	 * @return array<string, mixed>
	 */
	abstract protected function build_payload( array $messages, array $context ): array;

	/**
	 * Extract a reply from a decoded successful response.
	 *
	 * @param array<string, mixed> $body Decoded response body.
	 * @return array<string, mixed>|\WP_Error
	 */
	abstract protected function parse_response( array $body ): array|\WP_Error;

	/**
	 * Authentication headers required by the provider.
	 *
	 * @return array<string, string>
	 */
	protected function auth_headers(): array {
		return array();
	}

	/**
	 * Short admin-facing description.
	 */
	public function get_description(): string {
		return '';
	}

	/**
	 * Provider dashboard/API key URL.
	 */
	public function get_docs_url(): string {
		return '';
	}

	/**
	 * Default model used for requests.
	 */
	public function get_default_model(): string {
		return '';
	}

	/**
	 * The model for this provider. Override with the provider-specific filter.
	 */
	public function get_model(): string {
		$model = (string) $this->get_default_model();

		/**
		 * Filter the model used for a specific provider.
		 *
		 * @param string           $model    Model ID.
		 * @param AbstractProvider $provider Provider instance.
		 */
		$model = (string) apply_filters( 'aicbio_' . $this->get_id() . '_model', $model, $this );

		/**
		 * Filter the model used for any provider.
		 *
		 * @param string           $model    Model ID.
		 * @param string           $provider Provider ID.
		 * @param AbstractProvider $instance Provider instance.
		 */
		return (string) apply_filters( 'aicbio_provider_model', $model, $this->get_id(), $this );
	}

	/**
	 * Whether an API key has been saved for this provider.
	 */
	public function has_api_key(): bool {
		return '' !== $this->get_api_key();
	}

	/**
	 * Send a conversation to the provider.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Conversation, oldest first.
	 * @param array<string, mixed>                             $context  Context (settings, test flag).
	 * @return Chat_Response|\WP_Error
	 */
	public function respond( array $messages, array $context = array() ): Chat_Response|\WP_Error {
		$messages = $this->normalize_conversation( $messages );

		if ( ! $messages ) {
			return new \WP_Error(
				'aicbio_empty_conversation',
				__( 'There is no message to send to the assistant.', 'chatquip' )
			);
		}

		$api_key = $this->get_api_key();

		if ( '' === $api_key ) {
			return new \WP_Error(
				'aicbio_not_configured',
				__( 'The selected AI provider is not configured yet.', 'chatquip' )
			);
		}

		$settings = isset( $context['settings'] ) && is_array( $context['settings'] )
			? $context['settings']
			: Settings::get();

		$context['settings'] = $settings;

		$payload = $this->build_payload( $messages, $context );

		$started = microtime( true );
		$body    = $this->post( $this->endpoint(), $payload, $context );
		$latency = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$parsed = $this->parse_response( $body );

		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$reply = trim( (string) ( $parsed['reply'] ?? '' ) );

		if ( '' === $reply ) {
			return new \WP_Error(
				'aicbio_empty_response',
				__( 'The AI provider returned an empty response. Please try again.', 'chatquip' )
			);
		}

		$usage = isset( $parsed['usage'] ) && is_array( $parsed['usage'] )
			? $parsed['usage']
			: array();

		$meta = array(
			'provider'      => $this->get_id(),
			'model'         => (string) ( $parsed['model'] ?? $this->get_model() ),
			'finish_reason' => (string) ( $parsed['finish_reason'] ?? '' ),
			'usage'         => array(
				'prompt_tokens'     => (int) ( $usage['prompt_tokens'] ?? 0 ),
				'completion_tokens' => (int) ( $usage['completion_tokens'] ?? 0 ),
				'total_tokens'      => (int) ( $usage['total_tokens'] ?? 0 ),
			),
			'latency_ms'    => $latency,
		);

		return new Chat_Response( $reply, $meta );
	}

	/**
	 * Read the decrypted key for this provider.
	 *
	 * Read on every request so a key saved or removed during the same PHP
	 * request is reflected immediately.
	 */
	protected function get_api_key(): string {
		return Api_Key_Store::get( $this->get_id() );
	}

	/**
	 * POST JSON to the provider using the WordPress HTTP API.
	 *
	 * @param string               $url     Endpoint.
	 * @param array<string, mixed> $payload Request body.
	 * @param array<string, mixed> $context Request context.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function post( string $url, array $payload, array $context ): array|\WP_Error {
		$encoded = wp_json_encode( $payload );

		if ( false === $encoded ) {
			return new \WP_Error(
				'aicbio_encode_error',
				__( 'The request could not be prepared. Please try again.', 'chatquip' )
			);
		}

		$timeout = (int) apply_filters(
			'aicbio_request_timeout',
			! empty( $context['test'] ) ? 20 : 30,
			$this->get_id(),
			$context
		);
		$timeout = max( 5, min( 60, $timeout ) );

		$headers = array_merge(
			array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
			$this->auth_headers()
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $encoded,
				'user-agent'  => 'ChatQuip/' . AICBIO_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			$detail = $this->sanitize_error_text( $response->get_error_message() );
			$message = sprintf(
				/* translators: %s: AI provider name. */
				__( '%s could not be reached. Please check the site’s outbound connection and try again.', 'chatquip' ),
				$this->get_label()
			);

			if ( '' !== $detail ) {
				$message .= ' ' . $detail;
			}

			return new \WP_Error( 'aicbio_connection_error', $message );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$body   = json_decode( $raw, true );

		if ( $status < 200 || $status >= 300 ) {
			return new \WP_Error(
				'aicbio_provider_error',
				$this->format_http_error( $status, is_array( $body ) ? $body : array() )
			);
		}

		if ( ! is_array( $body ) ) {
			return new \WP_Error(
				'aicbio_invalid_response',
				__( 'The AI provider returned an invalid response. Please try again.', 'chatquip' )
			);
		}

		return $body;
	}

	/**
	 * Turn a provider HTTP error into a safe, useful message.
	 *
	 * @param int                  $status HTTP status.
	 * @param array<string, mixed> $body   Decoded response body.
	 */
	private function format_http_error( int $status, array $body ): string {
		$detail = $this->extract_error_detail( $body );

		if ( 401 === $status || 403 === $status ) {
			return sprintf(
				/* translators: %s: AI provider name. */
				__( 'The API key was rejected by %s. Check the key and try again.', 'chatquip' ),
				$this->get_label()
			);
		}

		if ( 404 === $status ) {
			return sprintf(
				/* translators: %s: AI provider name. */
				__( 'The %s endpoint or model was not found. Check the configured model and try again.', 'chatquip' ),
				$this->get_label()
			);
		}

		if ( 429 === $status ) {
			return sprintf(
				/* translators: %s: AI provider name. */
				__( '%s rate limit reached. Please wait a moment and try again.', 'chatquip' ),
				$this->get_label()
			);
		}

		if ( $status >= 500 ) {
			return sprintf(
				/* translators: %s: AI provider name. */
				__( '%s is temporarily unavailable. Please try again later.', 'chatquip' ),
				$this->get_label()
			);
		}

		$message = sprintf(
			/* translators: %s: AI provider name. */
			__( '%s rejected the request.', 'chatquip' ),
			$this->get_label()
		);

		return '' !== $detail ? $message . ' ' . $detail : $message;
	}

	/**
	 * Extract a short provider error message from a decoded body.
	 *
	 * @param array<string, mixed> $body Decoded body.
	 */
	private function extract_error_detail( array $body ): string {
		$detail = '';

		if ( isset( $body['error'] ) ) {
			if ( is_string( $body['error'] ) ) {
				$detail = $body['error'];
			} elseif ( is_array( $body['error'] ) ) {
				$detail = is_string( $body['error']['message'] ?? null )
					? (string) $body['error']['message']
					: (string) ( $body['error']['type'] ?? '' );
			}
		}

		if ( '' === $detail && is_string( $body['message'] ?? null ) ) {
			$detail = (string) $body['message'];
		}

		return $this->sanitize_error_text( $detail );
	}

	/**
	 * Remove credentials and internal detail from error text.
	 *
	 * @param string $text Raw text.
	 */
	protected function sanitize_error_text( string $text ): string {
		$text = trim( wp_strip_all_tags( $text ) );

		if ( '' === $text ) {
			return '';
		}

		$key = $this->get_api_key();

		if ( '' !== $key ) {
			$text = str_replace( $key, '[redacted]', $text );
		}

		$text = (string) preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [redacted]', $text );
		$text = (string) preg_replace( '/\s+/', ' ', $text );

		return $this->limit_text( $text, 220 );
	}

	/**
	 * Normalize conversation roles and merge consecutive messages.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Raw conversation.
	 * @return array<int, array{role: string, content: string}>
	 */
	protected function normalize_conversation( array $messages ): array {
		$clean = array();

		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) ) {
				continue;
			}

			$role = isset( $message['role'] ) && 'assistant' === $message['role'] ? 'assistant' : 'user';
			$text = isset( $message['content'] ) && is_string( $message['content'] )
				? trim( $message['content'] )
				: '';

			if ( '' === $text ) {
				continue;
			}

			$text = $this->limit_text( $text, 8000 );
			$last = $clean ? $clean[ count( $clean ) - 1 ] : null;

			if ( $last && $last['role'] === $role ) {
				$clean[ count( $clean ) - 1 ]['content'] .= "\n\n" . $text;
				continue;
			}

			$clean[] = array(
				'role'    => $role,
				'content' => $text,
			);
		}

		// Anthropic and Gemini expect a conversation to start with a user turn.
		while ( $clean && 'assistant' === $clean[0]['role'] ) {
			array_shift( $clean );
		}

		return $clean;
	}

	/**
	 * Build the system instruction for a conversation.
	 *
	 * @param array<string, mixed> $context Request context.
	 */
	protected function system_prompt( array $context ): string {
		$settings = $context['settings'] ?? Settings::get();

		$context_text = isset( $context['ai_context'] ) && is_string( $context['ai_context'] )
			? trim( $context['ai_context'] )
			: '';

		if ( '' === $context_text ) {
			$context_text = AIService::instance()->get_context();
		}

		/**
		 * Filter the system prompt sent to the AI provider.
		 *
		 * @param string           $prompt  System prompt.
		 * @param array<string, mixed> $settings Plugin settings.
		 * @param AbstractProvider $provider Provider instance.
		 */
		return (string) apply_filters( 'aicbio_system_prompt', $context_text, $settings, $this );
	}

	/**
	 * Maximum output tokens, using a small budget for connection tests.
	 *
	 * @param array<string, mixed> $context Request context.
	 */
	protected function max_output_tokens( array $context ): int {
		$default = ! empty( $context['test'] ) ? 32 : 1024;

		$max = (int) apply_filters( 'aicbio_max_output_tokens', $default, $this->get_id(), $context );

		return max( 16, min( 4096, $max ) );
	}

	/**
	 * Temperature sent to providers that support it.
	 */
	protected function temperature(): float {
		$value = (float) apply_filters( 'aicbio_temperature', 0.7, $this->get_id() );

		return max( 0.0, min( 2.0, $value ) );
	}

	/**
	 * Multibyte-safe truncation.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum characters.
	 */
	protected function limit_text( string $text, int $max ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}

		return substr( $text, 0, $max );
	}
}
