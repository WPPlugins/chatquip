<?php
/**
 * Plugin Name:       ChatQuip – AI Website Assistant
 * Description:       A modern, customizable AI-powered website assistant for WordPress, built with React.
 * Version:           1.10.3
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            srsean19
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chatquip
 * Domain Path:       /languages
 *
 * @package AICBIO
 */

defined( 'ABSPATH' ) || exit;

define( 'AICBIO_VERSION', '1.10.3' );
define( 'AICBIO_PLUGIN_FILE', __FILE__ );
define( 'AICBIO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AICBIO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AICBIO_OPTION_NAME', 'aicbio_settings' );

/**
 * Load Composer dependencies (bundled PDF parser, for example) when present.
 */
$aicbio_vendor_autoload = AICBIO_PLUGIN_DIR . 'vendor/autoload.php';

if ( is_readable( $aicbio_vendor_autoload ) ) {
	require_once $aicbio_vendor_autoload;
}

unset( $aicbio_vendor_autoload );

/**
 * Lightweight PSR-4 style autoloader for the AICBIO namespace.
 *
 * Exact class names are tried first so integration classes can live in files
 * named after the class, e.g.:
 *
 * AICBIO\AIService                 -> includes/AIService.php
 * AICBIO\Providers\GeminiProvider  -> includes/providers/GeminiProvider.php
 *
 * The WordPress-style fallback keeps the original classes working:
 *
 * AICBIO\Settings                  -> includes/class-settings.php
 * AICBIO\Providers\Chat_Provider   -> includes/providers/class-chat-provider.php
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'AICBIO\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$class    = (string) array_pop( $parts );
		$folder   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';

		$candidates = array(
			AICBIO_PLUGIN_DIR . 'includes/' . $folder . $class . '.php',
			AICBIO_PLUGIN_DIR . 'includes/' . $folder . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php',
		);

		foreach ( $candidates as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'AICBIO\\Plugin', 'activate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		AICBIO\Plugin::instance()->boot();
	}
);
