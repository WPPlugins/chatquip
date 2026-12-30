<?php
/**
 * Anthropic Claude provider adapter.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Sends conversations to the Anthropic Messages API.
 */
final class ClaudeProvider extends AbstractProvider {

	/**
	 * Anthropic API version header.
	 */
	private const API_VERSION = '2023-06-01';

	/**
	 * Provider ID.
	 */
	public function get_id(): string {
		return 'claude';
	}

	/**
	 * Provider label.
	 */
	public function get_label(): string {
		return __( 'Anthropic Claude', 'chatquip' );
	}

	/**
	 * Admin description.
	 */
	public function get_description(): string {
		return __( 'Anthropic’s Claude models, accessed through the Messages API.', 'chatquip' );
	}

	/**
	 * API key page.
	 */
	public function get_docs_url(): string {
		return 'https://console.anthropic.com/settings/keys';
	}

	/**
	 * Default model.
	 */
	public function get_default_model(): string {
		return 'claude-haiku-4-5';
	}

	/**
	 * Messages endpoint.
	 */
	protected function endpoint(): string {
		return (string) apply_filters( 'aicbio_claude_endpoint', 'https://api.anthropic.com/v1/messages', $this );
	}

	/**
	 * Anthropic authentication headers.
	 *
	 * @return array<string, string>
	 */
	protected function auth_headers(): array {
		return array(
			'x-api-key'         => $this->get_api_key(),
			'anthropic-version' => self::API_VERSION,
		);
	}

	/**
	 * Build a Messages API request.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Normalized conversation.
	 * @param array<string, mixed>                             $context  Context.
	 * @return array<string, mixed>
	 */
	protected function build_payload( array $messages, array $context ): array {
		return array(
			'model'       => $this->get_model(),
			'max_tokens'  => $this->max_output_tokens( $context ),
			'system'      => $this->system_prompt( $context ),
			'messages'    => $messages,
			'temperature' => min( 1.0, $this->temperature() ),
		);
	}

	/**
	 * Parse a Messages API response.
	 *
	 * @param array<string, mixed> $body Decoded response.
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function parse_response( array $body ): array|\WP_Error {
		$content = $body['content'] ?? null;

		if ( ! is_array( $content ) ) {
			return new \WP_Error(
				'aicbio_claude_invalid_response',
				__( 'Claude returned an unexpected response. Please try again.', 'chatquip' )
			);
		}

		$text = '';

		foreach ( $content as $block ) {
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
				$text .= $block['text'];
			}
		}

		$usage = isset( $body['usage'] ) && is_array( $body['usage'] ) ? $body['usage'] : array();
		$input = (int) ( $usage['input_tokens'] ?? 0 );
		$out   = (int) ( $usage['output_tokens'] ?? 0 );

		return array(
			'reply'         => trim( $text ),
			'model'         => (string) ( $body['model'] ?? $this->get_model() ),
			'finish_reason' => (string) ( $body['stop_reason'] ?? '' ),
			'usage'         => array(
				'prompt_tokens'     => $input,
				'completion_tokens' => $out,
				'total_tokens'      => $input + $out,
			),
		);
	}
}
