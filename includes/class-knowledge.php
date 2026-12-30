<?php
/**
 * Knowledge base documents and credentials.
 *
 * This class stores uploaded files and the API keys used by the knowledge
 * pipeline. Text extraction, embedding and Pinecone indexing are handled by the
 * ingestion service when it is enabled; the admin tab only needs a safe place to
 * collect and persist the configuration.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Knowledge base file and credential storage.
 */
final class Knowledge {

	/**
	 * Non-autoloaded option that stores uploaded document metadata.
	 */
	public const FILES_OPTION = 'aicbio_knowledge_files';

	/**
	 * Key ID for the Pinecone API key.
	 */
	public const PINECONE_KEY = 'pinecone';

	/**
	 * Prefix for embedding provider keys.
	 */
	public const EMBEDDING_KEY_PREFIX = 'embedding_';

	/**
	 * Default maximum upload size in bytes.
	 */
	public const DEFAULT_MAX_FILE_SIZE = 10485760;

	/**
	 * Default allowed file extensions.
	 */
	public const ALLOWED_EXTENSIONS = array( 'pdf', 'docx', 'txt', 'md', 'csv' );

	/**
	 * Prefix for document blob options.
	 */
	private const BLOB_OPTION_PREFIX = 'aicbio_knowledge_blob_';

	/**
	 * Hook registration.
	 */
	public static function register_hooks(): void {
		add_filter( 'aicbio_managed_providers', array( __CLASS__, 'managed_providers' ) );
	}

	/**
	 * Register the knowledge credentials with the encrypted key store.
	 *
	 * @param string[] $providers Managed provider IDs.
	 * @return string[]
	 */
	public static function managed_providers( array $providers ): array {
		$providers[] = self::PINECONE_KEY;

		foreach ( array_keys( Settings::embedding_providers() ) as $provider ) {
			$providers[] = self::EMBEDDING_KEY_PREFIX . $provider;
		}

		return array_values( array_unique( array_map( 'sanitize_key', $providers ) ) );
	}

	/**
	 * Non-sensitive state for the admin application.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_state(): array {
		$settings = Settings::get();

		return array(
			'files'              => self::get_files(),
			'keys'               => array(
				'pinecone'  => Api_Key_Store::has( self::PINECONE_KEY ),
				'embedding' => self::embedding_key_status(),
			),
			'providers'          => self::providers_for_js(),
			'activeProvider'     => self::embedding_provider( $settings ),
			'coreEmbeddings'     => Knowledge_Embeddings::uses_core_embeddings(),
			'maxUploadSize'      => self::max_file_size(),
			'maxUploadSizeLabel' => size_format( self::max_file_size() ),
			'allowedExtensions'  => self::allowed_extensions(),
		);
	}

	/**
	 * The configured embedding provider, falling back to a valid ID.
	 *
	 * @param array<string, mixed> $settings Optional settings array.
	 */
	public static function embedding_provider( array $settings = array() ): string {
		$settings  = $settings ? $settings : Settings::get();
		$provider  = sanitize_key( (string) ( $settings['knowledge_embedding_provider'] ?? 'openai' ) );
		$providers = Settings::embedding_providers();

		if ( isset( $providers[ $provider ] ) ) {
			return $provider;
		}

		return isset( $providers['openai'] ) ? 'openai' : (string) array_key_first( $providers );
	}

	/**
	 * Whether each embedding provider has a saved key.
	 *
	 * @return array<string, bool>
	 */
	public static function embedding_key_status(): array {
		$status = array();

		foreach ( array_keys( Settings::embedding_providers() ) as $provider ) {
			$status[ $provider ] = Api_Key_Store::has( self::EMBEDDING_KEY_PREFIX . $provider );
		}

		return $status;
	}

	/**
	 * Provider and model options for the React form.
	 *
	 * @return array<int, array{value: string, label: string, defaultModel: string, models: array<int, array{value: string, label: string}>}>
	 */
	public static function providers_for_js(): array {
		$out = array();

		foreach ( Settings::embedding_providers() as $id => $provider ) {
			$models = array();

			foreach ( (array) ( $provider['models'] ?? array() ) as $model_id => $label ) {
				$models[] = array(
					'value' => (string) $model_id,
					'label' => (string) $label,
				);
			}

			$out[] = array(
				'value'        => (string) $id,
				'label'        => (string) ( $provider['label'] ?? $id ),
				'defaultModel' => (string) ( $provider['default'] ?? ( $models[0]['value'] ?? '' ) ),
				'models'       => $models,
			);
		}

		return $out;
	}

	/**
	 * Save a Pinecone or embedding API key.
	 *
	 * @param string $type     pinecone|embedding.
	 * @param mixed  $key      Raw key.
	 * @param string $provider Embedding provider for embedding keys.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function save_key( string $type, mixed $key, string $provider = '' ): array|\WP_Error {
		$key_id = self::resolve_key_id( $type, $provider );

		if ( is_wp_error( $key_id ) ) {
			return $key_id;
		}

		$key = Api_Key_Store::normalize( $key );

		if ( strlen( $key ) < 8 ) {
			return new \WP_Error(
				'aicbio_invalid_api_key',
				__( 'Enter a valid API key.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		if ( ! Api_Key_Store::save( $key_id, $key ) ) {
			return new \WP_Error(
				'aicbio_key_storage_failed',
				__( 'The API key could not be stored securely. Check that the sodium or OpenSSL PHP extension is available.', 'chatquip' ),
				array( 'status' => 500 )
			);
		}

		return self::get_state();
	}

	/**
	 * Remove a Pinecone or embedding API key.
	 *
	 * @param string $type     pinecone|embedding.
	 * @param string $provider Embedding provider for embedding keys.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function remove_key( string $type, string $provider = '' ): array|\WP_Error {
		$key_id = self::resolve_key_id( $type, $provider );

		if ( is_wp_error( $key_id ) ) {
			return $key_id;
		}

		Api_Key_Store::delete( $key_id );

		return self::get_state();
	}

	/**
	 * Resolve a key type and provider into a managed key ID.
	 *
	 * @param string $type     pinecone|embedding.
	 * @param string $provider Embedding provider.
	 * @return string|\WP_Error
	 */
	private static function resolve_key_id( string $type, string $provider ): string|\WP_Error {
		$type = sanitize_key( $type );

		if ( self::PINECONE_KEY === $type ) {
			return self::PINECONE_KEY;
		}

		if ( 'embedding' !== $type ) {
			return new \WP_Error(
				'aicbio_invalid_key_type',
				__( 'Invalid key type.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$provider = sanitize_key( $provider );

		if ( '' === $provider ) {
			$provider = self::embedding_provider();
		}

		$providers = Settings::embedding_providers();

		if ( ! isset( $providers[ $provider ] ) ) {
			return new \WP_Error(
				'aicbio_invalid_embedding_provider',
				__( 'Choose a valid embedding provider.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		return self::EMBEDDING_KEY_PREFIX . $provider;
	}

	/**
	 * Uploaded documents, newest first.
	 *
	 * @param bool $include_internal Include the stored filename for internal jobs.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_files( bool $include_internal = false ): array {
		$stored = get_option( self::FILES_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$files = array();

		foreach ( $stored as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$id   = isset( $entry['id'] ) ? sanitize_text_field( (string) $entry['id'] ) : '';
			$name = isset( $entry['name'] ) ? sanitize_file_name( (string) $entry['name'] ) : '';

			if ( '' === $id || '' === $name ) {
				continue;
			}

			$size     = absint( $entry['size'] ?? 0 );
			$uploaded = absint( $entry['uploaded_at'] ?? 0 );

			$out = array(
				'id'            => $id,
				'name'          => $name,
				'type'          => sanitize_mime_type( (string) ( $entry['type'] ?? '' ) ),
				'size'          => $size,
				'sizeLabel'     => size_format( $size ),
				'uploadedAt'    => $uploaded,
				'uploadedLabel' => $uploaded
					? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $uploaded )
					: '',
				'extension'     => strtoupper( (string) pathinfo( $name, PATHINFO_EXTENSION ) ),
			);

			if ( $include_internal ) {
				$out['file'] = basename( (string) ( $entry['file'] ?? '' ) );
			}

			$files[] = $out;
		}

		usort(
			$files,
			static function ( array $a, array $b ): int {
				return $b['uploadedAt'] <=> $a['uploadedAt'];
			}
		);

		return $files;
	}

	/**
	 * Store an uploaded document in the private knowledge directory.
	 *
	 * @param array<string, mixed> $file Entry from $_FILES.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function upload_file( array $file ): array|\WP_Error {
		if ( empty( $file['tmp_name'] ) || empty( $file['name'] ) || ! isset( $file['error'], $file['size'] ) ) {
			return new \WP_Error(
				'aicbio_upload_missing',
				__( 'No file was uploaded.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$error = (int) $file['error'];

		if ( UPLOAD_ERR_OK !== $error ) {
			return new \WP_Error(
				'aicbio_upload_failed',
				self::upload_error_message( $error ),
				array( 'status' => 400 )
			);
		}

		if ( (int) $file['size'] <= 0 ) {
			return new \WP_Error(
				'aicbio_empty_file',
				__( 'The selected file is empty.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		if ( (int) $file['size'] > self::max_file_size() ) {
			return new \WP_Error(
				'aicbio_file_too_large',
				sprintf(
					/* translators: %s: maximum file size. */
					__( 'Documents cannot exceed %s.', 'chatquip' ),
					size_format( self::max_file_size() )
				),
				array( 'status' => 400 )
			);
		}

		$name      = sanitize_file_name( (string) $file['name'] );
		$extension = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( ! in_array( $extension, self::allowed_extensions(), true ) ) {
			return new \WP_Error(
				'aicbio_invalid_file_type',
				__( 'This file type is not supported. Upload a PDF, DOCX, TXT, Markdown or CSV file.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$mime = self::detect_mime( (string) $file['tmp_name'], $name );

		if ( ! self::is_allowed_mime( $extension, $mime ) ) {
			return new \WP_Error(
				'aicbio_invalid_file_type',
				__( 'The file contents do not match an allowed document type.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$tmp_name = (string) $file['tmp_name'];

		if ( ! is_uploaded_file( $tmp_name ) ) {
			return new \WP_Error(
				'aicbio_upload_failed',
				__( 'The uploaded file could not be read.', 'chatquip' ),
				array( 'status' => 500 )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = file_get_contents( $tmp_name );

		if ( false === $contents ) {
			return new \WP_Error(
				'aicbio_upload_failed',
				__( 'The uploaded file could not be read.', 'chatquip' ),
				array( 'status' => 500 )
			);
		}

		$actual_size = strlen( $contents );

		if ( $actual_size <= 0 || $actual_size > self::max_file_size() ) {
			return new \WP_Error(
				'aicbio_file_too_large',
				__( 'The uploaded file exceeds the allowed size.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$id       = wp_generate_uuid4();
		$blob_key = self::blob_option_name( $id );

		if ( ! add_option( $blob_key, base64_encode( $contents ), '', 'no' ) ) {
			return new \WP_Error(
				'aicbio_upload_failed',
				__( 'The file could not be saved. Please try again.', 'chatquip' ),
				array( 'status' => 500 )
			);
		}

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( $blob_key => 'off' ) );
		}

		$files = get_option( self::FILES_OPTION, array() );

		if ( ! is_array( $files ) ) {
			$files = array();
		}

		$files[] = array(
			'id'          => $id,
			'name'        => $name,
			'type'        => sanitize_mime_type( $mime ),
			'size'        => $actual_size,
			'uploaded_at' => time(),
		);

		self::save_files( $files );

		return self::get_state();
	}

	/**
	 * Delete an uploaded document and its stored file.
	 *
	 * @param string $id Document ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function delete_file( string $id ): array|\WP_Error {
		$id    = sanitize_text_field( $id );
		$files = get_option( self::FILES_OPTION, array() );

		if ( ! is_array( $files ) ) {
			$files = array();
		}

		$found = false;
		$next  = array();

		foreach ( $files as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			if ( (string) ( $entry['id'] ?? '' ) === $id ) {
				$found = true;
				$blob  = isset( $entry['id'] ) ? sanitize_text_field( (string) $entry['id'] ) : '';

				if ( '' !== $blob ) {
					delete_option( self::blob_option_name( $blob ) );
				}

				continue;
			}

			$next[] = $entry;
		}

		if ( ! $found ) {
			return new \WP_Error(
				'aicbio_file_not_found',
				__( 'The document could not be found.', 'chatquip' ),
				array( 'status' => 404 )
			);
		}

		self::save_files( $next );

		return self::get_state();
	}

	/**
	 * Maximum accepted upload size.
	 */
	public static function max_file_size(): int {
		$limit    = (int) apply_filters( 'aicbio_knowledge_max_file_size', self::DEFAULT_MAX_FILE_SIZE );
		$wp_limit = (int) wp_max_upload_size();

		if ( $wp_limit > 0 ) {
			$limit = min( $limit, $wp_limit );
		}

		return max( 1, $limit );
	}

	/**
	 * Allowed file extensions.
	 *
	 * @return string[]
	 */
	public static function allowed_extensions(): array {
		$extensions = (array) apply_filters( 'aicbio_knowledge_allowed_extensions', self::ALLOWED_EXTENSIONS );
		$clean      = array();

		foreach ( $extensions as $extension ) {
			$extension = strtolower( sanitize_key( (string) $extension ) );

			if ( '' !== $extension ) {
				$clean[] = $extension;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Database option name for one stored document.
	 *
	 * @param string $id Document ID.
	 */
	private static function blob_option_name( string $id ): string {
		return self::BLOB_OPTION_PREFIX . sanitize_text_field( $id );
	}

	/**
	 * Materialize a stored document into a temporary file for extraction.
	 *
	 * @param array<string, mixed> $entry Document metadata.
	 * @return string|\WP_Error Temporary path, or an error.
	 */
	public static function file_path( array $entry ): string|\WP_Error {
		$id = isset( $entry['id'] ) ? sanitize_text_field( (string) $entry['id'] ) : '';

		if ( '' === $id ) {
			return new \WP_Error(
				'aicbio_file_not_found',
				__( 'The document could not be found.', 'chatquip' )
			);
		}

		$blob = get_option( self::blob_option_name( $id ), '' );

		if ( ! is_string( $blob ) || '' === $blob ) {
			return new \WP_Error(
				'aicbio_file_not_found',
				__( 'The document could not be found.', 'chatquip' )
			);
		}

		$contents = base64_decode( $blob, true );

		if ( false === $contents ) {
			return new \WP_Error(
				'aicbio_file_decode_failed',
				__( 'The stored document could not be decoded.', 'chatquip' )
			);
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$tmp = wp_tempnam( 'chatquip-knowledge-' );

		if ( ! $tmp ) {
			return new \WP_Error(
				'aicbio_temp_file_failed',
				__( 'A temporary file could not be created for the document.', 'chatquip' )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $tmp, $contents ) ) {
			wp_delete_file( $tmp );

			return new \WP_Error(
				'aicbio_temp_file_failed',
				__( 'The document could not be prepared for reading.', 'chatquip' )
			);
		}

		return $tmp;
	}

	/**
	 * Save document metadata without autoloading it.
	 *
	 * @param array<int, array<string, mixed>> $files Files.
	 */
	private static function save_files( array $files ): void {
		$files = array_values( $files );

		if ( false === get_option( self::FILES_OPTION, false ) ) {
			add_option( self::FILES_OPTION, $files, '', 'no' );
		} else {
			update_option( self::FILES_OPTION, $files, false );
		}

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( self::FILES_OPTION => 'off' ) );
		}
	}

	/**
	 * Delete a temporary materialized document.
	 *
	 * @param string $path Temporary path.
	 */
	public static function cleanup_temp_path( string $path ): void {
		$temp = wp_normalize_path( trailingslashit( get_temp_dir() ) );
		$real = wp_normalize_path( $path );

		if ( '' !== $path && str_starts_with( $real, $temp ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Detect the real MIME type of an upload.
	 *
	 * @param string $tmp       Temporary path.
	 * @param string $name      Original filename.
	 */
	private static function detect_mime( string $tmp, string $name ): string {
		$check = wp_check_filetype_and_ext( $tmp, $name, self::wordpress_mimes() );

		if ( is_array( $check ) && ! empty( $check['type'] ) ) {
			return sanitize_mime_type( (string) $check['type'] );
		}

		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );

			if ( false !== $finfo ) {
				$mime = finfo_file( $finfo, $tmp );
				finfo_close( $finfo );

				if ( is_string( $mime ) && '' !== $mime ) {
					return sanitize_mime_type( $mime );
				}
			}
		}

		if ( function_exists( 'mime_content_type' ) ) {
			$mime = mime_content_type( $tmp );

			if ( is_string( $mime ) && '' !== $mime ) {
				return sanitize_mime_type( $mime );
			}
		}

		return '';
	}

	/**
	 * Whether a MIME type is allowed for an extension.
	 *
	 * @param string $extension Extension.
	 * @param string $mime      Detected MIME type.
	 */
	private static function is_allowed_mime( string $extension, string $mime ): bool {
		$allowed = self::allowed_mime_types();

		return isset( $allowed[ $extension ] ) && in_array( $mime, $allowed[ $extension ], true );
	}

	/**
	 * MIME types accepted for each extension.
	 *
	 * @return array<string, string[]>
	 */
	private static function allowed_mime_types(): array {
		return array(
			'pdf'  => array( 'application/pdf' ),
			'docx' => array(
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'application/zip',
			),
			'txt'  => array( 'text/plain' ),
			'md'   => array( 'text/plain', 'text/markdown', 'text/x-markdown' ),
			'csv'  => array( 'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel' ),
		);
	}

	/**
	 * MIME map used for upload validation.
	 *
	 * @return array<string, string>
	 */
	private static function wordpress_mimes(): array {
		return array(
			'pdf'  => 'application/pdf',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'txt'  => 'text/plain',
			'md'   => 'text/plain',
			'csv'  => 'text/csv',
		);
	}

	/**
	 * Human-readable upload error.
	 *
	 * @param int $error PHP upload error code.
	 */
	private static function upload_error_message( int $error ): string {
		switch ( $error ) {
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return __( 'The file is larger than the server upload limit.', 'chatquip' );
			case UPLOAD_ERR_PARTIAL:
				return __( 'The file was only partially uploaded. Please try again.', 'chatquip' );
			case UPLOAD_ERR_NO_FILE:
				return __( 'No file was uploaded.', 'chatquip' );
			default:
				return __( 'The file could not be uploaded. Please try again.', 'chatquip' );
		}
	}
}
