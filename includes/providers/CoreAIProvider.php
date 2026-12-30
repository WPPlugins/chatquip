<?php
/**
 * WordPress AI Client provider.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

use AICBIO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Routes chat requests through the WordPress AI Client on WordPress 7.0+.
 *
 * The site owner configures the provider once under Settings → Connectors.
 * This adapter never stores provider credentials.
 */
final class CoreAIProvider extends Chat_Provider {

	/**
	 * Provider ID.
	 */
	public function get_id(): string {
		return 'wordpress-ai';
	}

	/**
	 * Provider label.
	 */
	public function get_label(): string {
		return __( 'WordPress AI Client', 'chatquip' );
	}

	/**
	 * Provider description.
	 */
	public function get_description(): string {
		return __( 'Uses the AI provider configured under Settings → Connectors. No API key is stored by this plugin.', 'chatquip' );
	}

	/**
	 * Link to the core Connectors screen.
	 */
	public function get_docs_url(): string {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * The core client chooses a model from the site's configured connectors.
	 */
	public function get_model(): string {
		return __( 'Site default', 'chatquip' );
	}

	/**
	 * Whether the WordPress AI Client is available in this WordPress version.
	 */
	public static function is_available(): bool {
		return function_exists( 'wp_ai_client_prompt' )
			&& function_exists( 'wp_supports_ai' )
			&& wp_supports_ai();
	}

	/**
	 * Whether the site has a connector that can generate text.
	 */
	public static function is_site_configured(): bool {
		if ( ! self::is_available() ) {
			return false;
		}

		try {
			return (bool) wp_ai_client_prompt()->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Whether the site has a connector that can generate text.
	 */
	public function is_configured(): bool {
		return self::is_site_configured();
	}

	/**
	 * Produce a reply through the WordPress AI Client.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Conversation, oldest first.
	 * @param array<string, mixed>                             $context  Context (settings, test flag).
	 * @return Chat_Response|\WP_Error
	 */
	public function respond( array $messages, array $context = array() ): Chat_Response|\WP_Error {
		if ( ! self::is_available() ) {
			return new \WP_Error(
				'aicbio_not_configured',
				__( 'The WordPress AI Client is not available on this site. Use a direct provider or upgrade WordPress.', 'chatquip' )
			);
		}

		if ( ! $this->is_configured() ) {
			return new \WP_Error(
				'aicbio_not_configured',
				__( 'Configure an AI provider under Settings → Connectors before using the WordPress AI Client.', 'chatquip' )
			);
		}

		$messages = $this->normalize_messages( $messages );

		if ( ! $messages ) {
			return new \WP_Error(
				'aicbio_empty_conversation',
				__( 'There is no message to send to the assistant.', 'chatquip' )
			);
		}

		$last_user_index = null;

		foreach ( $messages as $index => $message ) {
			if ( 'user' === $message['role'] ) {
				$last_user_index = $index;
			}
		}

		if ( null === $last_user_index ) {
			return new \WP_Error(
				'aicbio_empty_conversation',
				__( 'There is no visitor message to send to the assistant.', 'chatquip' )
			);
		}

		$settings = isset( $context['settings'] ) && is_array( $context['settings'] )
			? $context['settings']
			: Settings::get();

		$context['settings'] = $settings;

		$system = isset( $context['ai_context'] ) ? (string) $context['ai_context'] : '';

		/**
		 * Filter the final system instruction sent to the WordPress AI Client.
		 *
		 * @param string             $system  System instruction.
		 * @param array<string,mixed> $settings Plugin settings.
		 * @param CoreAIProvider     $provider Provider instance.
		 */
		$system = (string) apply_filters( 'aicbio_system_prompt', $system, $settings, $this );

		$prompt  = $messages[ $last_user_index ]['content'];
		$history = array_slice( $messages, 0, $last_user_index );

		$temperature = (float) apply_filters( 'aicbio_temperature', 0.7, $this->get_id() );
		$max_tokens  = (int) apply_filters( 'aicbio_max_output_tokens', 1024, $this->get_id(), $context );
		$max_tokens  = max( 1, min( 8192, $max_tokens ) );

		$started = microtime( true );

		try {
			$builder = wp_ai_client_prompt( $prompt );

			if ( '' !== $system ) {
				$builder->using_system_instruction( $system );
			}

			$builder->using_temperature( $temperature );
			$builder->using_max_tokens( $max_tokens );

			/**
			 * Filter preferred models for the WordPress AI Client.
			 *
			 * Leave empty to let WordPress choose the site's configured model.
			 *
			 * @param string[]        $models  Preferred model IDs.
			 * @param array<string,mixed> $context Request context.
			 */
			$models = (array) apply_filters( 'aicbio_core_ai_model_preferences', array(), $context );

			if ( $models ) {
				$builder->using_model_preference( ...array_values( $models ) );
			}

			$history_objects = $this->history_objects( $history );

			if ( $history_objects ) {
				$builder->with_history( ...$history_objects );
			} elseif ( $history ) {
				// Keep older turns in the prompt if the core message DTOs are unavailable.
				$builder = wp_ai_client_prompt(
					$this->transcript( array_merge( $history, array( $messages[ $last_user_index ] ) ) )
				);

				if ( '' !== $system ) {
					$builder->using_system_instruction( $system );
				}

				$builder->using_temperature( $temperature );
				$builder->using_max_tokens( $max_tokens );

				if ( $models ) {
					$builder->using_model_preference( ...array_values( $models ) );
				}
			}

			$text = $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new \WP_Error(
				'aicbio_core_ai_error',
				__( 'The WordPress AI Client could not complete the request. Please try again.', 'chatquip' )
			);
		}

		if ( is_wp_error( $text ) ) {
			return $text;
		}

		$reply = trim( (string) $text );

		if ( '' === $reply ) {
			return new \WP_Error(
				'aicbio_empty_response',
				__( 'The WordPress AI Client returned an empty response. Please try again.', 'chatquip' )
			);
		}

		return new Chat_Response(
			$reply,
			array(
				'provider'   => $this->get_id(),
				'model'      => $this->get_model(),
				'usage'      => array(
					'prompt_tokens'     => 0,
					'completion_tokens' => 0,
					'total_tokens'      => 0,
				),
				'latency_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
			)
		);
	}

	/**
	 * Normalize the internal conversation shape.
	 *
	 * @param array<int, mixed> $messages Raw messages.
	 * @return array<int, array{role: string, content: string}>
	 */
	private function normalize_messages( array $messages ): array {
		$clean = array();

		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) ) {
				continue;
			}

			$role    = isset( $message['role'] ) ? strtolower( (string) $message['role'] ) : '';
			$content = isset( $message['content'] ) ? trim( (string) $message['content'] ) : '';

			if ( '' === $content || ! in_array( $role, array( 'user', 'assistant', 'bot', 'model' ), true ) ) {
				continue;
			}

			$clean[] = array(
				'role'    => 'user' === $role ? 'user' : 'assistant',
				'content' => $content,
			);
		}

		return $clean;
	}

	/**
	 * Build core AI Client message objects for prior turns.
	 *
	 * @param array<int, array{role: string, content: string}> $messages History.
	 * @return array<int, object>
	 */
	private function history_objects( array $messages ): array {
		$part_class  = '\\WordPress\\AiClient\\Messages\\DTO\\MessagePart';
		$user_class  = '\\WordPress\\AiClient\\Messages\\DTO\\UserMessage';
		$model_class = '\\WordPress\\AiClient\\Messages\\DTO\\ModelMessage';

		if ( ! class_exists( $part_class ) || ! class_exists( $user_class ) || ! class_exists( $model_class ) ) {
			return array();
		}

		$objects = array();

		foreach ( $messages as $message ) {
			$text = trim( (string) ( $message['content'] ?? '' ) );

			if ( '' === $text ) {
				continue;
			}

			$part      = new $part_class( $text );
			$class     = 'user' === ( $message['role'] ?? '' ) ? $user_class : $model_class;
			$objects[] = new $class( array( $part ) );
		}

		return $objects;
	}

	/**
	 * Build a plain transcript fallback.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Messages.
	 */
	private function transcript( array $messages ): string {
		$lines = array();

		foreach ( $messages as $message ) {
			$lines[] = ( 'user' === $message['role'] ? 'Visitor' : 'Assistant' ) . ': ' . $message['content'];
		}

		return implode( "\n\n", $lines );
	}
}
