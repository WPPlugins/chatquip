<?php
/**
 * Frontend widget integration.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues widget assets and prints the React mount point.
 */
final class Widget {

	/**
	 * Whether the widget was enqueued for this request.
	 *
	 * @var bool
	 */
	private bool $enqueued = false;

	/**
	 * Hook registration.
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'render_root' ) );
	}

	/**
	 * Determine whether the widget should load.
	 */
	private function should_display(): bool {
		if ( is_admin() || is_feed() || is_embed() || is_robots() ) {
			return false;
		}

		$settings = Settings::get();

		if ( empty( $settings['enabled'] ) ) {
			return false;
		}

		/**
		 * Filter whether the chatbot should render on the current request.
		 *
		 * @param bool                 $display  Whether to display.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		return (bool) apply_filters( 'aicbio_should_display', true, $settings );
	}

	/**
	 * Enqueue widget script, style, CSS variables and config.
	 */
	public function enqueue(): void {
		if ( ! $this->should_display() ) {
			return;
		}

		Assets::register_widget();

		if ( ! wp_script_is( 'aicbio-widget', 'registered' ) ) {
			return;
		}

		wp_enqueue_style( 'aicbio-widget' );
		wp_add_inline_style( 'aicbio-widget', self::inline_css( Settings::get() ) );

		wp_enqueue_script( 'aicbio-widget' );
		wp_add_inline_script(
			'aicbio-widget',
			'window.aicbioWidget = ' . wp_json_encode( $this->config() ) . ';',
			'before'
		);

		$this->enqueued = true;
	}

	/**
	 * Print the React mount point.
	 */
	public function render_root(): void {
		if ( ! $this->enqueued ) {
			return;
		}

		echo '<div id="aicbio-root" class="aicbio-root"></div>';
	}

	/**
	 * Data passed to the widget application.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		return array(
			'restUrl'  => esc_url_raw( rest_url( 'chatquip/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'settings' => Settings::get_public(),
			'version'  => AICBIO_VERSION,
		);
	}

	/**
	 * Build the CSS custom properties for the current settings.
	 *
	 * Only validated values (hex colors, clamped integers) reach this method,
	 * so the generated CSS is safe to print.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	public static function inline_css( array $settings ): string {
		$colors = $settings['colors'];
		$vars   = array(
			'--aicbio-primary'     => $colors['primary'],
			'--aicbio-secondary'   => $colors['secondary'],
			'--aicbio-bg'          => $colors['background'],
			'--aicbio-text'        => $colors['text'],
			'--aicbio-user-bubble' => $colors['user_bubble'],
			'--aicbio-user-text'   => $colors['user_text'],
			'--aicbio-bot-bubble'  => $colors['bot_bubble'],
			'--aicbio-bot-text'    => $colors['bot_text'],
			'--aicbio-button'      => $colors['button'],
			'--aicbio-button-icon' => $colors['button_icon'],
			'--aicbio-header-bg'   => $colors['header_bg'],
			'--aicbio-header-text' => $colors['header_text'],
			'--aicbio-radius'      => (int) $settings['radius'] . 'px',
			'--aicbio-width'       => (int) $settings['width'] . 'px',
			'--aicbio-height'      => (int) $settings['height'] . 'px',
		);

		$css = '#aicbio-root{';

		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}

		return $css . '}';
	}
}
