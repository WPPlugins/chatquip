<?php
/**
 * Provider registry.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

use AICBIO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Collects available chat providers.
 *
 * Extend via the `aicbio_providers` filter:
 *
 *     add_filter( 'aicbio_providers', function ( $providers ) {
 *         $providers['openai'] = new My_OpenAI_Provider();
 *         return $providers;
 *     } );
 */
final class Provider_Registry {

	/**
	 * Singleton instance.
	 *
	 * @var Provider_Registry|null
	 */
	private static ?Provider_Registry $instance = null;

	/**
	 * Registered providers keyed by ID.
	 *
	 * @var array<string, Chat_Provider>
	 */
	private array $providers = array();

	/**
	 * Whether the registry has collected providers.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Get the singleton.
	 */
	public static function instance(): Provider_Registry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Collect built-in and third-party providers once.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Prefer the core WordPress AI Client on WordPress 7.0+.
		if ( CoreAIProvider::is_available() ) {
			$this->register( new CoreAIProvider() );
		}

		// Built-in direct adapters. These remain available as a fallback for
		// WordPress 6.6–6.9 and for sites that have not configured a connector.
		$this->register( new GeminiProvider() );
		$this->register( new ClaudeProvider() );
		$this->register( new OpenAIProvider() );
		$this->register( new DeepSeekProvider() );
		$this->register( new Mock_Provider() );

		/**
		 * Filter the available chat providers.
		 *
		 * @param array<string, Chat_Provider> $providers Providers keyed by ID.
		 */
		$providers = apply_filters( 'aicbio_providers', $this->providers );

		$this->providers = array();

		if ( is_iterable( $providers ) ) {
			foreach ( $providers as $provider ) {
				if ( $provider instanceof Chat_Provider ) {
					$this->register( $provider );
				}
			}
		}
	}

	/**
	 * Register a provider.
	 *
	 * @param Chat_Provider $provider Provider instance.
	 */
	public function register( Chat_Provider $provider ): void {
		$id = sanitize_key( $provider->get_id() );

		if ( '' === $id ) {
			return;
		}

		$this->providers[ $id ] = $provider;
	}

	/**
	 * Get a provider by ID.
	 *
	 * @param string $id Provider ID.
	 */
	public function get( string $id ): ?Chat_Provider {
		$this->boot();

		return $this->providers[ $id ] ?? null;
	}

	/**
	 * The provider selected in settings.
	 *
	 * There is deliberately no fallback: only the administrator's selected
	 * provider may process chat requests.
	 */
	public function get_active(): ?Chat_Provider {
		$settings = Settings::get();
		$provider = $this->get( sanitize_key( (string) ( $settings['provider'] ?? '' ) ) );

		return $provider;
	}

	/**
	 * All providers keyed by ID.
	 *
	 * @return array<string, Chat_Provider>
	 */
	public function all(): array {
		$this->boot();

		return $this->providers;
	}

	/**
	 * Provider choices for select fields.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	public function options(): array {
		$options = array();

		foreach ( $this->all() as $id => $provider ) {
			$options[] = array(
				'value' => $id,
				'label' => $provider->get_label(),
			);
		}

		return $options;
	}
}
