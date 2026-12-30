<?php
/**
 * Admin settings page.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the React-powered settings screen.
 */
final class Admin {

	/**
	 * Admin page slug.
	 */
	private const SLUG = 'chatquip';

	/**
	 * Hook registration.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( AICBIO_PLUGIN_FILE ),
			array( $this, 'plugin_action_links' )
		);
	}

	/**
	 * Add the top-level admin menu item.
	 */
	public function register_page(): void {
		add_menu_page(
			__( 'ChatQuip – AI Website Assistant', 'chatquip' ),
			__( 'ChatQuip', 'chatquip' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * Add a settings shortcut on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function plugin_action_links( array $links ): array {
		$url = admin_url( 'admin.php?page=' . self::SLUG );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'chatquip' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Enqueue the admin application on our screen only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}

		// Registers the media scripts (wp-media) used by the avatar pickers.
		wp_enqueue_media();

		Assets::register_admin();

		wp_enqueue_style( 'aicbio-admin' );
		wp_enqueue_script( 'aicbio-admin' );

		wp_add_inline_script(
			'aicbio-admin',
			'window.aicbioAdmin = ' . wp_json_encode( $this->config() ) . ';',
			'before'
		);
	}

	/**
	 * Render the app container.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'chatquip' ) );
		}

		echo '<div class="wrap aicbio-admin-wrap"><div id="aicbio-admin"></div></div>';
	}

	/**
	 * Data passed to the admin application.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		return array(
			'restUrl'   => esc_url_raw( rest_url( 'chatquip/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'settings'  => Settings::get_for_admin(),
			'ai'        => AIService::instance()->get_admin_state(),
			'aiContext' => AIService::instance()->get_context_state(),
			'knowledge' => Knowledge::get_state(),
			'version'   => AICBIO_VERSION,
		);
	}
}
