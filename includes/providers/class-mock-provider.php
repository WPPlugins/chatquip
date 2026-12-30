<?php
/**
 * Built-in demo provider.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

use AICBIO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Returns a configurable canned reply so the plugin works out of the box.
 *
 * Use `{message}` in the configured reply to echo the visitor's message.
 */
final class Mock_Provider extends Chat_Provider {

	/**
	 * Provider ID.
	 */
	public function get_id(): string {
		return 'mock';
	}

	/**
	 * Provider label.
	 */
	public function get_label(): string {
		return __( 'Demo (canned reply)', 'chatquip' );
	}

	/**
	 * Build a canned reply.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Conversation.
	 * @param array<string, mixed>                             $context  Context.
	 * @return Chat_Response|\WP_Error
	 */
	public function respond( array $messages, array $context = array() ): Chat_Response|\WP_Error {
		$settings = Settings::get();
		$lines    = preg_split( '/\r\n|\r|\n/', (string) $settings['mock_reply'] );

		if ( ! is_array( $lines ) ) {
			$lines = array();
		}

		$templates = array_values( array_filter( array_map( 'trim', $lines ) ) );

		$last_user = '';

		foreach ( array_reverse( $messages ) as $message ) {
			if ( 'user' === ( $message['role'] ?? '' ) ) {
				$last_user = (string) ( $message['content'] ?? '' );
				break;
			}
		}

		$reply = $templates ? $templates[ array_rand( $templates ) ] : __( 'This is a demo reply.', 'chatquip' );

		return new Chat_Response(
			str_replace( '{message}', $last_user, $reply ),
			array( 'demo' => true )
		);
	}
}
