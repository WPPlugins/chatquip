<?php
/**
 * Settings storage, defaults and sanitization.
 *
 * All settings live in a single option as an associative array so reads are
 * cheap and versioned migrations stay simple.
 *
 * @package AICBIO
 */

namespace AICBIO;

use AICBIO\Providers\CoreAIProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Settings repository.
 */
final class Settings {

	/**
	 * Default maximum message length in characters.
	 */
	public const DEFAULT_MESSAGE_LENGTH = 2000;

	/**
	 * Lowest configurable message length.
	 */
	public const MIN_MESSAGE_LENGTH = 100;

	/**
	 * Highest configurable message length.
	 */
	public const MAX_MESSAGE_LENGTH = 5000;

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'            => true,
			'name'               => __( 'Chat Assistant', 'chatquip' ),
			'welcome_message'    => __( 'Hi there 👋 How can I help you today?', 'chatquip' ),
			'placeholder'        => __( 'Type your message…', 'chatquip' ),
			'max_message_length' => self::DEFAULT_MESSAGE_LENGTH,
			'position'           => 'right',
			'radius'             => 14,
			'width'              => 380,
			'height'             => 560,
			'colors'             => array(
				'primary'     => '#4f46e5',
				'secondary'   => '#eef2ff',
				'background'  => '#ffffff',
				'text'        => '#1f2937',
				'user_bubble' => '#4f46e5',
				'user_text'   => '#ffffff',
				'bot_bubble'  => '#f3f4f6',
				'bot_text'    => '#1f2937',
				'button'      => '#4f46e5',
				'button_icon' => '#ffffff',
				'header_bg'   => '#4f46e5',
				'header_text' => '#ffffff',
			),
			'avatars'            => array(
				'bot'  => 0,
				'user' => 0,
			),
			'provider'           => CoreAIProvider::is_site_configured() ? 'wordpress-ai' : 'mock',
			'knowledge_embedding_provider'  => 'openai',
			'knowledge_embedding_model'     => 'text-embedding-3-small',
			'knowledge_pinecone_index'      => '',
			'knowledge_retrieval_enabled'   => true,
			'knowledge_retrieval_top_k'     => 5,
			'knowledge_retrieval_max_chars' => 6000,
			'mock_reply'         => __( "Thanks for your message! I'm a demo assistant. Configure an AI provider to enable real conversations.", 'chatquip' ),
			'typing_indicator'   => true,
			'auto_open_delay'    => 0,
			'hide_on_mobile'     => false,
		);
	}

	/**
	 * Embedding providers and the models available for the knowledge base.
	 *
	 * @return array<string, array{label: string, default: string, models: array<string, string>}>
	 */
	public static function embedding_providers(): array {
		$providers = array(
			'openai' => array(
				'label'   => __( 'OpenAI', 'chatquip' ),
				'default' => 'text-embedding-3-small',
				'models'  => array(
					'text-embedding-3-small' => __( 'text-embedding-3-small (1,536 dimensions)', 'chatquip' ),
					'text-embedding-3-large' => __( 'text-embedding-3-large (3,072 dimensions)', 'chatquip' ),
					'text-embedding-ada-002' => __( 'text-embedding-ada-002 (1,536 dimensions)', 'chatquip' ),
				),
			),
			'gemini' => array(
				'label'   => __( 'Google Gemini', 'chatquip' ),
				'default' => 'gemini-embedding-001',
				'models'  => array(
					'gemini-embedding-001' => __( 'gemini-embedding-001 (3,072 dimensions)', 'chatquip' ),
					'text-embedding-004'   => __( 'text-embedding-004 (768 dimensions)', 'chatquip' ),
				),
			),
		);

		/**
		 * Filter the embedding providers and models offered for the knowledge base.
		 *
		 * @param array<string, array{label: string, default: string, models: array<string, string>}> $providers Providers keyed by ID.
		 */
		return (array) apply_filters( 'aicbio_embedding_providers', $providers );
	}

	/**
	 * Ensure the option exists on activation.
	 */
	public static function install_defaults(): void {
		if ( false === get_option( AICBIO_OPTION_NAME, false ) ) {
			add_option( AICBIO_OPTION_NAME, self::defaults() );
		}
	}

	/**
	 * Read the fully sanitized settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( AICBIO_OPTION_NAME, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::sanitize( $stored, self::defaults() );
	}

	/**
	 * Persist a settings array.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed> Saved settings.
	 */
	public static function update( array $input ): array {
		$sanitized = self::sanitize( $input, self::get() );

		update_option( AICBIO_OPTION_NAME, $sanitized );

		return $sanitized;
	}

	/**
	 * Frontend-safe settings with resolved avatar URLs.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_public(): array {
		$settings = self::get();

		return array(
			'enabled'            => $settings['enabled'],
			'name'               => $settings['name'],
			'welcome_message'    => $settings['welcome_message'],
			'placeholder'        => $settings['placeholder'],
			'max_message_length' => $settings['max_message_length'],
			'position'           => $settings['position'],
			'radius'             => $settings['radius'],
			'width'              => $settings['width'],
			'height'             => $settings['height'],
			'colors'             => $settings['colors'],
			'avatars'            => self::resolve_avatars( $settings['avatars'] ),
			'typing_indicator'   => $settings['typing_indicator'],
			'auto_open_delay'    => $settings['auto_open_delay'],
			'hide_on_mobile'     => $settings['hide_on_mobile'],
		);
	}

	/**
	 * Full settings for the admin application, including resolved avatars.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_for_admin(): array {
		$settings            = self::get();
		$settings['avatars'] = self::resolve_avatars( $settings['avatars'] );

		return $settings;
	}

	/**
	 * Sanitize a raw settings array against a fallback array.
	 *
	 * @param array<string, mixed> $input    Raw input.
	 * @param array<string, mixed> $fallback Values used when input keys are missing.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, array $fallback ): array {
		$defaults = self::defaults();
		$out      = array();

		$out['enabled']         = self::to_bool( $input['enabled'] ?? $fallback['enabled'] ?? $defaults['enabled'] );
		$out['name']            = self::limit_text( trim( sanitize_text_field( (string) ( $input['name'] ?? $fallback['name'] ?? $defaults['name'] ) ) ), 80 );
		$out['welcome_message'] = self::limit_text( trim( sanitize_textarea_field( (string) ( $input['welcome_message'] ?? $fallback['welcome_message'] ?? $defaults['welcome_message'] ) ) ), 500 );
		$out['placeholder']     = self::limit_text( trim( sanitize_text_field( (string) ( $input['placeholder'] ?? $fallback['placeholder'] ?? $defaults['placeholder'] ) ) ), 120 );

		if ( '' === $out['name'] ) {
			$out['name'] = $defaults['name'];
		}

		if ( '' === $out['placeholder'] ) {
			$out['placeholder'] = $defaults['placeholder'];
		}

		$out['max_message_length'] = self::clamp_int(
			$input['max_message_length'] ?? $fallback['max_message_length'] ?? $defaults['max_message_length'],
			self::MIN_MESSAGE_LENGTH,
			self::MAX_MESSAGE_LENGTH,
			self::DEFAULT_MESSAGE_LENGTH
		);

		$position        = sanitize_key( (string) ( $input['position'] ?? $fallback['position'] ?? $defaults['position'] ) );
		$out['position'] = in_array( $position, array( 'right', 'left' ), true ) ? $position : 'right';
		$out['radius']   = self::clamp_int( $input['radius'] ?? $fallback['radius'] ?? $defaults['radius'], 0, 40, 14 );
		$out['width']    = self::clamp_int( $input['width'] ?? $fallback['width'] ?? $defaults['width'], 300, 480, 380 );
		$out['height']   = self::clamp_int( $input['height'] ?? $fallback['height'] ?? $defaults['height'], 420, 760, 560 );

		$colors_in = is_array( $input['colors'] ?? null ) ? $input['colors'] : array();
		$colors_fb = is_array( $fallback['colors'] ?? null ) ? $fallback['colors'] : $defaults['colors'];

		foreach ( array_keys( $defaults['colors'] ) as $key ) {
			$value           = $colors_in[ $key ] ?? $colors_fb[ $key ] ?? '';
			$sanitized_color = sanitize_hex_color( $value );

			$out['colors'][ $key ] = $sanitized_color ? $sanitized_color : $defaults['colors'][ $key ];
		}

		$avatars_in = is_array( $input['avatars'] ?? null ) ? $input['avatars'] : array();
		$avatars_fb = is_array( $fallback['avatars'] ?? null ) ? $fallback['avatars'] : $defaults['avatars'];

		$out['avatars'] = array(
			'bot'  => self::avatar_id( $avatars_in['bot'] ?? $avatars_fb['bot'] ?? 0 ),
			'user' => self::avatar_id( $avatars_in['user'] ?? $avatars_fb['user'] ?? 0 ),
		);

		$provider        = sanitize_key( (string) ( $input['provider'] ?? $fallback['provider'] ?? $defaults['provider'] ) );
		$out['provider'] = '' !== $provider ? $provider : $defaults['provider'];

		$embedding_providers = self::embedding_providers();
		$embedding_provider  = sanitize_key(
			(string) (
				$input['knowledge_embedding_provider']
					?? $fallback['knowledge_embedding_provider']
					?? $defaults['knowledge_embedding_provider']
			)
		);

		if ( ! isset( $embedding_providers[ $embedding_provider ] ) ) {
			$embedding_provider = isset( $embedding_providers['openai'] )
				? 'openai'
				: (string) array_key_first( $embedding_providers );
		}

		if ( '' === $embedding_provider ) {
			$embedding_provider = 'openai';
		}

		$out['knowledge_embedding_provider'] = $embedding_provider;

		$embedding_model = sanitize_key(
			(string) (
				$input['knowledge_embedding_model']
					?? $fallback['knowledge_embedding_model']
					?? $defaults['knowledge_embedding_model']
			)
		);

		$embedding_models = isset( $embedding_providers[ $embedding_provider ]['models'] )
			&& is_array( $embedding_providers[ $embedding_provider ]['models'] )
			? $embedding_providers[ $embedding_provider ]['models']
			: array();

		if ( ! isset( $embedding_models[ $embedding_model ] ) ) {
			$embedding_model = (string) ( $embedding_providers[ $embedding_provider ]['default'] ?? '' );
		}

		if ( '' === $embedding_model ) {
			$embedding_model = 'text-embedding-3-small';
		}

		$out['knowledge_embedding_model'] = $embedding_model;

		$pinecone_index = strtolower(
			sanitize_text_field(
				(string) (
					$input['knowledge_pinecone_index']
						?? $fallback['knowledge_pinecone_index']
						?? $defaults['knowledge_pinecone_index']
				)
			)
		);

		$pinecone_index = (string) preg_replace( '/[^a-z0-9-]/', '', $pinecone_index );
		$pinecone_index = trim( $pinecone_index, '-' );

		$out['knowledge_pinecone_index'] = substr( $pinecone_index, 0, 45 );

		$out['knowledge_retrieval_enabled'] = self::to_bool(
			$input['knowledge_retrieval_enabled']
				?? $fallback['knowledge_retrieval_enabled']
				?? $defaults['knowledge_retrieval_enabled']
		);

		$out['knowledge_retrieval_top_k'] = self::clamp_int(
			$input['knowledge_retrieval_top_k'] ?? $fallback['knowledge_retrieval_top_k'] ?? $defaults['knowledge_retrieval_top_k'],
			1,
			20,
			5
		);

		$out['knowledge_retrieval_max_chars'] = self::clamp_int(
			$input['knowledge_retrieval_max_chars'] ?? $fallback['knowledge_retrieval_max_chars'] ?? $defaults['knowledge_retrieval_max_chars'],
			500,
			20000,
			6000
		);

		$out['mock_reply'] = self::limit_text(
			trim( sanitize_textarea_field( (string) ( $input['mock_reply'] ?? $fallback['mock_reply'] ?? $defaults['mock_reply'] ) ) ),
			1000
		);

		if ( '' === $out['mock_reply'] ) {
			$out['mock_reply'] = $defaults['mock_reply'];
		}

		$out['typing_indicator'] = self::to_bool( $input['typing_indicator'] ?? $fallback['typing_indicator'] ?? $defaults['typing_indicator'] );
		$out['auto_open_delay']  = self::clamp_int( $input['auto_open_delay'] ?? $fallback['auto_open_delay'] ?? $defaults['auto_open_delay'], 0, 60, 0 );
		$out['hide_on_mobile']   = self::to_bool( $input['hide_on_mobile'] ?? $fallback['hide_on_mobile'] ?? $defaults['hide_on_mobile'] );

		return $out;
	}

	/**
	 * Resolve attachment IDs into arrays with URL and id.
	 *
	 * @param array<string, int> $avatars Avatar attachment IDs.
	 * @return array<string, array{id: int, url: string}>
	 */
	private static function resolve_avatars( array $avatars ): array {
		$resolved = array();

		foreach ( array( 'bot', 'user' ) as $key ) {
			$id  = absint( $avatars[ $key ] ?? 0 );
			$url = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';

			$resolved[ $key ] = array(
				'id'  => $id,
				'url' => $url ? esc_url_raw( $url ) : '',
			);
		}

		return $resolved;
	}

	/**
	 * Coerce a value to an integer within bounds.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 * @param int   $fallback Fallback when value is not numeric.
	 */
	private static function clamp_int( mixed $value, int $min, int $max, int $fallback ): int {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}

		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Extract an attachment ID from an int or an object-like array.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function avatar_id( mixed $value ): int {
		if ( is_array( $value ) ) {
			$value = $value['id'] ?? 0;
		}

		return absint( $value );
	}

	/**
	 * Interpret common truthy values.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function to_bool( mixed $value ): bool {
		return (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Multibyte-safe string truncation.
	 *
	 * @param string $text Text to trim.
	 * @param int    $max  Maximum characters.
	 */
	private static function limit_text( string $text, int $max ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}

		return substr( $text, 0, $max );
	}
}
