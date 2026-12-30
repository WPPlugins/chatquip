<?php
/**
 * Chat response value object.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable provider response.
 */
final class Chat_Response {

	/**
	 * Constructor.
	 *
	 * @param string               $reply Plain-text reply.
	 * @param array<string, mixed> $meta  Optional metadata (tokens, model, ...).
	 */
	public function __construct(
		private string $reply,
		private array $meta = array()
	) {}

	/**
	 * The reply text.
	 */
	public function get_reply(): string {
		return $this->reply;
	}

	/**
	 * Response metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function get_meta(): array {
		return $this->meta;
	}
}
