<?php
/**
 * Main plugin container.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin modules together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Get the plugin instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		Settings::install_defaults();
		AIService::install_default_context();
	}

	/**
	 * Boot the plugin.
	 */
	public function boot(): void {
		Providers\Provider_Registry::instance();

		Knowledge::register_hooks();

		( new Rest_Api() )->register_hooks();
		( new Knowledge_Rest() )->register_hooks();
		( new Admin() )->register_hooks();
		( new Widget() )->register_hooks();
	}
}
