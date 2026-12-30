<?php
/**
 * Encrypted API key storage.
 *
 * Keys live in their own non-autoloaded options, one per provider, so switching
 * providers never discards a previously saved key. Values are encrypted at rest
 * with a key derived from the site's WordPress salts. The plaintext key is only
 * ever read by the server-side provider adapters.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes encrypted provider credentials.
 */
final class Api_Key_Store {

	/**
	 * Option name prefix.
	 */
	private const OPTION_PREFIX = 'aicbio_api_key_';

	/**
	 * Sodium secretbox payload prefix.
	 */
	private const SODIUM_PREFIX = 'wpci1:';

	/**
	 * OpenSSL AES-256-GCM payload prefix.
	 */
	private const OPENSSL_PREFIX = 'wpci2:';

	/**
	 * Providers that can hold a key managed by this plugin.
	 *
	 * @return string[]
	 */
	public static function managed_providers(): array {
		$providers = array( 'gemini', 'claude', 'openai', 'deepseek' );

		/**
		 * Filter the providers whose keys are stored by ChatQuip – AI Website Assistant.
		 *
		 * Add a provider ID here when a third-party adapter extends
		 * AbstractProvider and should reuse the encrypted key form.
		 *
		 * @param string[] $providers Provider IDs.
		 */
		$providers = apply_filters( 'aicbio_managed_providers', $providers );

		return array_values( array_unique( array_map( 'sanitize_key', (array) $providers ) ) );
	}

	/**
	 * Whether a provider is managed by this plugin.
	 *
	 * @param string $provider Provider ID.
	 */
	public static function is_managed( string $provider ): bool {
		return in_array( sanitize_key( $provider ), self::managed_providers(), true );
	}

	/**
	 * Read and decrypt a provider key.
	 *
	 * @param string $provider Provider ID.
	 */
	public static function get( string $provider ): string {
		$provider = sanitize_key( $provider );

		if ( ! self::is_managed( $provider ) ) {
			return '';
		}

		$stored = get_option( self::option_name( $provider ), '' );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}

		if ( str_starts_with( $stored, self::SODIUM_PREFIX ) ) {
			return self::decrypt_sodium( substr( $stored, strlen( self::SODIUM_PREFIX ) ) );
		}

		if ( str_starts_with( $stored, self::OPENSSL_PREFIX ) ) {
			return self::decrypt_openssl( substr( $stored, strlen( self::OPENSSL_PREFIX ) ) );
		}

		return '';
	}

	/**
	 * Whether a provider has a stored key.
	 *
	 * @param string $provider Provider ID.
	 */
	public static function has( string $provider ): bool {
		return '' !== self::get( $provider );
	}

	/**
	 * Normalize user input into a usable API key.
	 *
	 * @param mixed $key Raw input.
	 */
	public static function normalize( mixed $key ): string {
		if ( ! is_string( $key ) ) {
			return '';
		}

		$key = trim( $key );

		if ( 0 === stripos( $key, 'bearer ' ) ) {
			$key = trim( substr( $key, 7 ) );
		}

		// API keys are printable ASCII. Strip whitespace, control characters and
		// invisible Unicode characters that often arrive when keys are pasted.
		$key = preg_replace( '/[^\x21-\x7E]/', '', $key );

		if ( ! is_string( $key ) ) {
			return '';
		}

		return substr( $key, 0, 512 );
	}

	/**
	 * Encrypt and store a provider key.
	 *
	 * @param string $provider Provider ID.
	 * @param mixed  $key      Raw key.
	 */
	public static function save( string $provider, mixed $key ): bool {
		$provider = sanitize_key( $provider );
		$key      = self::normalize( $key );

		if ( ! self::is_managed( $provider ) || strlen( $key ) < 8 ) {
			return false;
		}

		$encrypted = self::encrypt( $key );

		if ( '' === $encrypted ) {
			return false;
		}

		$option = self::option_name( $provider );

		if ( false === get_option( $option, false ) ) {
			$saved = add_option( $option, $encrypted, '', 'no' );
		} else {
			$saved = update_option( $option, $encrypted, false );
		}

		if ( ! $saved ) {
			return false;
		}

		// WordPress 6.6 supports explicit autoload values. Make sure secrets are
		// never loaded into the alloptions cache.
		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( $option => 'off' ) );
		}

		return true;
	}

	/**
	 * Delete a stored provider key.
	 *
	 * @param string $provider Provider ID.
	 */
	public static function delete( string $provider ): bool {
		$provider = sanitize_key( $provider );

		if ( ! self::is_managed( $provider ) ) {
			return false;
		}

		return delete_option( self::option_name( $provider ) );
	}

	/**
	 * Get the option name for a provider.
	 *
	 * @param string $provider Provider ID.
	 */
	public static function option_name( string $provider ): string {
		return self::OPTION_PREFIX . sanitize_key( $provider );
	}

	/**
	 * Encrypt a plaintext key.
	 *
	 * @param string $plain Plaintext key.
	 */
	private static function encrypt( string $plain ): string {
		$secret = self::secret();

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			try {
				$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$cipher = sodium_crypto_secretbox( $plain, $nonce, $secret );
			} catch ( \Throwable $e ) {
				return '';
			}

			return self::SODIUM_PREFIX . base64_encode( $nonce . $cipher );
		}

		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			try {
				$iv  = random_bytes( 12 );
				$tag = '';

				$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, $iv, $tag );
			} catch ( \Throwable $e ) {
				return '';
			}

			if ( false === $cipher ) {
				return '';
			}

			return self::OPENSSL_PREFIX . base64_encode( $iv . $tag . $cipher );
		}

		return '';
	}

	/**
	 * Decrypt a sodium secretbox payload.
	 *
	 * @param string $payload Base64-encoded nonce + ciphertext.
	 */
	private static function decrypt_sodium( string $payload ): string {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}

		$binary = base64_decode( $payload, true );

		if ( false === $binary || strlen( $binary ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}

		$nonce  = substr( $binary, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $binary, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::secret() );
		} catch ( \Throwable $e ) {
			return '';
		}

		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * Decrypt an AES-256-GCM payload.
	 *
	 * @param string $payload Base64-encoded iv + tag + ciphertext.
	 */
	private static function decrypt_openssl( string $payload ): string {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$binary = base64_decode( $payload, true );

		if ( false === $binary || strlen( $binary ) <= 28 ) {
			return '';
		}

		$iv     = substr( $binary, 0, 12 );
		$tag    = substr( $binary, 12, 16 );
		$cipher = substr( $binary, 28 );
		$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );

		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * Derive the encryption secret from site salts.
	 *
	 * Existing keys become unreadable if the salts are rotated, which is the
	 * expected behaviour: the administrator re-enters the key once.
	 */
	private static function secret(): string {
		$material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|' . wp_salt( 'logged_in' );

		return hash( 'sha256', $material, true );
	}
}
