<?php
/**
 * Script and style registration.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Registers built assets with dependencies extracted at build time.
 */
final class Assets {

	/**
	 * Register frontend widget assets.
	 */
	public static function register_widget(): void {
		self::register_script( 'widget' );
		self::register_style( 'widget' );
	}

	/**
	 * Register admin assets.
	 */
	public static function register_admin(): void {
		self::register_script( 'admin' );
		self::register_style( 'admin' );
	}

	/**
	 * Register a built script.
	 *
	 * @param string $name Entry name (admin|widget).
	 */
	private static function register_script( string $name ): void {
		$handle = 'aicbio-' . $name;
		$path   = AICBIO_PLUGIN_DIR . "assets/build/{$name}.js";

		if ( ! is_readable( $path ) ) {
			return;
		}

		$asset = self::asset_meta( $name );
		$deps  = $asset['dependencies'];

		wp_register_script(
			$handle,
			AICBIO_PLUGIN_URL . "assets/build/{$name}.js",
			$deps,
			$asset['version'],
			true
		);

		wp_set_script_translations( $handle, 'chatquip', AICBIO_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Register a built stylesheet.
	 *
	 * @param string $name Entry name (admin|widget).
	 */
	private static function register_style( string $name ): void {
		$handle = 'aicbio-' . $name;
		$path   = AICBIO_PLUGIN_DIR . "assets/build/style-{$name}.css";

		if ( ! is_readable( $path ) ) {
			return;
		}

		wp_register_style(
			$handle,
			AICBIO_PLUGIN_URL . "assets/build/style-{$name}.css",
			array(),
			AICBIO_VERSION
		);
	}

	/**
	 * Read the generated asset metadata.
	 *
	 * @param string $name Entry name.
	 * @return array{dependencies: string[], version: string}
	 */
	private static function asset_meta( string $name ): array {
		$asset_file = AICBIO_PLUGIN_DIR . "assets/build/{$name}.asset.php";
		$asset      = is_readable( $asset_file ) ? require $asset_file : array();
		$path       = AICBIO_PLUGIN_DIR . "assets/build/{$name}.js";

		return array(
			'dependencies' => isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] )
				? $asset['dependencies']
				: array( 'react-jsx-runtime', 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
			'version'      => ! empty( $asset['version'] )
				? (string) $asset['version']
				: ( is_readable( $path ) ? (string) filemtime( $path ) : AICBIO_VERSION ),
		);
	}
}
