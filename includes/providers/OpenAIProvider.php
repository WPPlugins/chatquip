<?php
/**
 * OpenAI provider adapter.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Sends conversations to the OpenAI chat completions API.
 */
final class OpenAIProvider extends AbstractProvider {

	/**
	 * Provider ID.
	 */
	public function get_id(): string {
		return 'openai';
	}

	/**
	 * Provider label.
	 */
	public function get_label(): string {
		return __( 'OpenAI', 'chatquip' );
	}

	/**
	 * Admin description.
	 */
	public function get_description(): string {
		return __( 'OpenAI’s GPT models, accessed through the Chat Completions API.', 'chatquip' );
	}

	/**
	 * API key page.
	 */
	public function get_docs_url(): string {
		return 'https://platform.openai.com/api-keys';
	}

	/**
	 * Default model.
	 */
	public function get_default_model(): string {
		return 'gpt-4o-mini';
	}

	/**
	 * Chat completions endpoint.
	 */
	protected function endpoint(): string {
		return (string) apply_filters( 'aicbio_openai_endpoint', 'https://api.openai.com/v1/chat/completions', $this );
	}

	/**
	 * Bearer authentication.
	 *
	 * @return array<string, string>
	 */
	protected function auth_headers(): array {
		return array( 'Authorization' => 'Bearer ' . $this->get_api_key() );
	}

	/**
	 * Build a chat completions request.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Normalized conversation.
	 * @param array<string, mixed>                             $context  Context.
	 * @return array<string, mixed>
	 */
	protected function build_payload( array $messages, array $context ): array {
		$system = array(
			array(
				'role'    => 'system',
				'content' => $this->system_prompt( $context ),
			),
		);

		return array(
			'model'       => $this->get_model(),
			'messages'    => array_merge( $system, $messages ),
			'temperature' => $this->temperature(),
			'max_tokens'  => $this->max_output_tokens( $context ),
		);
	}

	/**
	 * Parse a chat completions response.
	 *
	 * @param array<string, mixed> $body Decoded response.
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function parse_response( array $body ): array|\WP_Error {
		$content = $body['choices'][0]['message']['content'] ?? null;

		if ( is_array( $content ) ) {
			$text = '';

			foreach ( $content as $part ) {
				if ( is_array( $part ) && is_string( $part['text'] ?? null ) ) {
					$text .= $part['text'];
				}
			}

			$content = $text;
		}

		if ( ! is_string( $content ) ) {
			return new \WP_Error(
				'aicbio_openai_invalid_response',
				__( 'OpenAI returned an unexpected response. Please try again.', 'chatquip' )
			);
		}

		$usage = isset( $body['usage'] ) && is_array( $body['usage'] ) ? $body['usage'] : array();

		return array(
			'reply'         => trim( $content ),
			'model'         => (string) ( $body['model'] ?? $this->get_model() ),
			'finish_reason' => (string) ( $body['choices'][0]['finish_reason'] ?? '' ),
			'usage'         => array(
				'prompt_tokens'     => (int) ( $usage['prompt_tokens'] ?? 0 ),
				'completion_tokens' => (int) ( $usage['completion_tokens'] ?? 0 ),
				'total_tokens'      => (int) ( $usage['total_tokens'] ?? 0 ),
			),
		);
	}
}
