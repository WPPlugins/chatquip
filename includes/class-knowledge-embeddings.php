<?php
/**
 * Embedding generation for uploaded knowledge documents.
 *
 * This is intentionally a diagnostic pipeline: it extracts text, splits it into
 * chunks, calls the configured embedding provider and writes an inspectable log
 * file. Sending the chunks to Pinecone as documents is a separate step.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Generates embeddings and writes embedding logs.
 */
final class Knowledge_Embeddings {

	/**
	 * Default chunk size in characters.
	 */
	private const DEFAULT_CHUNK_SIZE = 1000;

	/**
	 * Default chunk overlap in characters.
	 */
	private const DEFAULT_CHUNK_OVERLAP = 200;

	/**
	 * Default embedding batch size.
	 */
	private const DEFAULT_BATCH_SIZE = 20;

	/**
	 * Default maximum number of chunks processed in one run.
	 */
	private const DEFAULT_MAX_CHUNKS = 100;

	/**
	 * Default maximum extracted characters per document.
	 */
	private const DEFAULT_MAX_TEXT_CHARS = 300000;

	/**
	 * Log filename prefix.
	 */
	private const LOG_PREFIX = 'embeddings-';

	/**
	 * Maximum number of bytes returned by the log viewer.
	 */
	private const LOG_READ_LIMIT = 262144;

	/**
	 * Number of recent logs to keep.
	 */
	private const LOG_RETENTION = 20;

	/**
	 * Prefix for log options.
	 */
	private const LOG_OPTION_PREFIX = 'aicbio_knowledge_log_';

	/**
	 * Option that indexes the stored logs.
	 */
	private const LOG_INDEX_OPTION = 'aicbio_knowledge_logs';

	/**
	 * Current log buffer.
	 */
	private static string $log_buffer = '';

	/**
	 * Generate embeddings for all uploaded documents.
	 *
	 * @param string        $provider Optional provider override from the form.
	 * @param string        $model    Optional model override from the form.
	 * @param callable|null $on_batch Optional callback receiving each generated batch.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function generate( string $provider = '', string $model = '', ?callable $on_batch = null ): array|\WP_Error {
		$providers = Settings::embedding_providers();
		$provider  = sanitize_key( $provider );

		if ( ! isset( $providers[ $provider ] ) ) {
			$provider = Knowledge::embedding_provider();
		}

		if ( ! isset( $providers[ $provider ] ) ) {
			return new \WP_Error(
				'aicbio_invalid_embedding_provider',
				__( 'Choose a valid embedding provider.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$model = sanitize_key( $model );

		if ( ! isset( $providers[ $provider ]['models'][ $model ] ) ) {
			$model = (string) ( $providers[ $provider ]['default'] ?? '' );
		}

		if ( '' === $model ) {
			return new \WP_Error(
				'aicbio_invalid_embedding_model',
				__( 'Choose a valid embedding model.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$core    = self::uses_core_embeddings();
		$api_key = $core ? '' : Api_Key_Store::get( Knowledge::EMBEDDING_KEY_PREFIX . $provider );

		if ( ! $core && '' === $api_key ) {
			return new \WP_Error(
				'aicbio_no_embedding_key',
				sprintf(
					/* translators: %s: embedding provider name. */
					__( 'Save an embedding API key for %s before generating embeddings.', 'chatquip' ),
					(string) ( $providers[ $provider ]['label'] ?? $provider )
				),
				array( 'status' => 400 )
			);
		}

		$files = Knowledge::get_files( true );

		if ( ! $files ) {
			return new \WP_Error(
				'aicbio_no_files',
				__( 'Upload at least one document before generating embeddings.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$log_name           = self::new_log_name();
		self::$log_buffer   = '';

		$max_chunks = max( 1, (int) apply_filters( 'aicbio_embeddings_max_chunks', self::DEFAULT_MAX_CHUNKS ) );
		$max_text   = max( 1000, (int) apply_filters( 'aicbio_embeddings_max_text_chars', self::DEFAULT_MAX_TEXT_CHARS ) );

		$total_chunks     = 0;
		$total_embeddings = 0;
		$stored           = 0;
		$dimensions       = 0;
		$success_files    = 0;
		$errors           = array();
		$preview_lines    = array();
		$truncated        = false;

		self::write( "ChatQuip – AI Website Assistant embedding generation\n" );
		self::write( 'Generated: ' . gmdate( 'c' ) . "\n" );
		self::write( 'Provider: ' . $provider . "\n" );
		self::write( 'Model: ' . $model . "\n" );
		self::write( 'Backend: ' . ( $core ? 'WordPress AI Client' : 'Direct provider API' ) . "\n" );
		self::write( 'Files selected: ' . count( $files ) . "\n" );
		self::write( str_repeat( '-', 72 ) . "\n\n" );

		foreach ( $files as $file ) {
			if ( $total_chunks >= $max_chunks ) {
				$truncated = true;
				self::write( "Run chunk limit reached. Increase aicbio_embeddings_max_chunks to process more.\n" );
				break;
			}

			$name = (string) ( $file['name'] ?? 'document' );
			$path = Knowledge::file_path( $file );

			self::write( 'File: ' . $name . "\n" );

			if ( is_wp_error( $path ) || '' === $path || ! is_readable( $path ) ) {
				$message = is_wp_error( $path )
					? $path->get_error_message()
					: __( 'The uploaded file could not be found.', 'chatquip' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			$text = self::extract_text( $path, $file );
			Knowledge::cleanup_temp_path( $path );

			if ( is_wp_error( $text ) ) {
				$message = self::safe_error( $text->get_error_message(), $api_key );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			$text = self::normalize_text( $text );

			if ( '' === $text ) {
				$message = __( 'No readable text was found in this document.', 'chatquip' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			if ( self::text_length( $text ) > $max_text ) {
				$text      = self::text_substr( $text, 0, $max_text );
				$truncated = true;
				self::write( 'Note: text truncated to ' . $max_text . " characters.\n" );
			}

			$chunks = self::chunk_text( $text );

			if ( ! $chunks ) {
				$message = __( 'The document did not produce any text chunks.', 'chatquip' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			$remaining = $max_chunks - $total_chunks;

			if ( count( $chunks ) > $remaining ) {
				$chunks    = array_slice( $chunks, 0, $remaining );
				$truncated = true;
				self::write( "Note: stopped at the per-run chunk limit.\n" );
			}

			self::write( 'Chunks: ' . count( $chunks ) . "\n\n" );

			if ( isset( $chunks[0] ) ) {
				self::write( 'First chunk preview: ' . self::text_substr( $chunks[0], 0, 300 ) . "\n\n" );
			}

			$file_failed = false;
			$file_chunks = 0;
			$file_dim    = 0;

			foreach ( array_chunk( $chunks, self::batch_size() ) as $batch ) {
				$vectors = self::embed_batch( array_values( $batch ), $provider, $model, $api_key );

				if ( is_wp_error( $vectors ) ) {
					$message = self::safe_error( $vectors->get_error_message(), $api_key );
					self::write( 'Status: FAILED' . "\n" );
					self::write( 'Error: ' . $message . "\n\n" );
					$errors[]    = array(
						'file'    => $name,
						'message' => $message,
					);
					$file_failed = true;
					break;
				}

				$batch_items = array();

				foreach ( $vectors as $index => $vector ) {
					$dim = count( $vector );

					if ( 0 !== $dimensions && $dim !== $dimensions ) {
						$message = sprintf(
							/* translators: 1: expected dimensions, 2: actual dimensions. */
							__( 'Embedding dimensions changed from %1$d to %2$d during the run.', 'chatquip' ),
							$dimensions,
							$dim
						);
						self::write( 'Status: FAILED' . "\n" );
						self::write( 'Error: ' . $message . "\n\n" );
						$errors[]    = array(
							'file'    => $name,
							'message' => $message,
						);
						$file_failed = true;
						break 2;
					}

					if ( 0 === $dimensions ) {
						$dimensions = $dim;
					}

					$file_dim = $dim;
					$chunk    = (string) ( $batch[ $index ] ?? '' );
					$norm     = self::norm( $vector );
					$first    = array_map(
						static function ( $value ): float {
							return round( (float) $value, 6 );
						},
						array_slice( $vector, 0, 6 )
					);

					$batch_items[] = array(
						'file'      => $name,
						'file_id'   => (string) ( $file['id'] ?? '' ),
						'chunk'     => $file_chunks,
						'text'      => $chunk,
						'embedding' => $vector,
					);

					$line = sprintf(
						'%1$s | chunk %2$d | chars=%3$d ~tokens=%4$d dims=%5$d norm=%6$.6f first=%7$s',
						$name,
						$file_chunks,
						self::text_length( $chunk ),
						(int) ceil( self::text_length( $chunk ) / 4 ),
						$dim,
						$norm,
						self::json( $first )
					);

					self::write( '[chunk ' . $file_chunks . '] chars=' . self::text_length( $chunk ) . ' ~tokens=' . (int) ceil( self::text_length( $chunk ) / 4 ) . ' dims=' . $dim . ' norm=' . number_format( $norm, 6, '.', '' ) . ' first=' . self::json( $first ) . "\n" );
					self::write( 'text: ' . self::text_substr( $chunk, 0, 300 ) . "\n" );
					self::write( 'embedding: ' . self::json( $vector ) . "\n\n" );

					if ( count( $preview_lines ) < 20 ) {
						$preview_lines[] = $line;
					}

					++$file_chunks;
					++$total_chunks;
					++$total_embeddings;
				}

				if ( is_callable( $on_batch ) && $batch_items ) {
					$callback_result = $on_batch( $batch_items, $provider, $model );

					if ( is_wp_error( $callback_result ) ) {
						$message = self::safe_error( $callback_result->get_error_message(), $api_key );
						self::write( 'Store: FAILED' . "\n" );
						self::write( 'Error: ' . $message . "\n\n" );
						$errors[]    = array(
							'file'    => $name,
							'message' => $message,
						);
						$file_failed = true;
						break;
					}

					$stored_count = is_array( $callback_result ) && isset( $callback_result['stored'] )
						? (int) $callback_result['stored']
						: count( $batch_items );

					$stored += $stored_count;
					self::write( 'Store: OK (' . $stored_count . " documents)\n\n" );
				}
			}

			if ( $file_failed ) {
				continue;
			}

			if ( $file_chunks > 0 ) {
				++$success_files;
				self::write( 'Status: OK' . "\n" );
				self::write( 'Embeddings: ' . $file_chunks . "\n" );
				self::write( 'Dimensions: ' . $file_dim . "\n\n" );
			}
		}

		self::write( str_repeat( '=', 72 ) . "\n" );
		self::write( "Summary\n" );
		self::write( 'Files processed: ' . $success_files . '/' . count( $files ) . "\n" );
		self::write( 'Chunks processed: ' . $total_chunks . "\n" );
		self::write( 'Embeddings generated: ' . $total_embeddings . "\n" );
		self::write( 'Documents stored: ' . $stored . "\n" );
		self::write( 'Dimensions: ' . $dimensions . "\n" );
		self::write( 'Errors: ' . count( $errors ) . "\n" );
		self::write( 'Truncated: ' . ( $truncated ? 'yes' : 'no' ) . "\n" );

		$log_content = self::$log_buffer;
		self::save_log( $log_name, $log_content );
		self::$log_buffer = '';

		$filename = $log_name;
		$size     = strlen( $log_content );

		return array(
			'provider'    => $provider,
			'model'       => $model,
			'files'       => $success_files,
			'filesTotal'  => count( $files ),
			'chunks'      => $total_chunks,
			'embeddings'  => $total_embeddings,
			'stored'      => $stored,
			'dimensions'  => $dimensions,
			'errors'      => $errors,
			'truncated'   => $truncated,
			'log'         => $filename,
			'logPath'     => $filename,
			'logSize'     => size_format( $size ),
			'preview'     => implode( "\n", $preview_lines ),
			'finishedAt'  => gmdate( 'c' ),
		);
	}

	/**
	 * Generate an embedding for a visitor question.
	 *
	 * Uses the configured embedding provider and model. Gemini receives the
	 * RETRIEVAL_QUERY task type so query and document embeddings share the same
	 * space while remaining optimized for their respective roles.
	 *
	 * @param string $text Query text.
	 * @return float[]|\WP_Error
	 */
	public static function embed_query( string $text ): array|\WP_Error {
		$text = trim( $text );

		if ( '' === $text ) {
			return new \WP_Error(
				'aicbio_empty_query',
				__( 'The search query is empty.', 'chatquip' )
			);
		}

		$providers = Settings::embedding_providers();
		$provider  = Knowledge::embedding_provider();

		if ( ! isset( $providers[ $provider ] ) ) {
			return new \WP_Error(
				'aicbio_invalid_embedding_provider',
				__( 'Choose a valid embedding provider.', 'chatquip' )
			);
		}

		$settings = Settings::get();
		$model    = sanitize_key( (string) ( $settings['knowledge_embedding_model'] ?? '' ) );

		if ( ! isset( $providers[ $provider ]['models'][ $model ] ) ) {
			$model = (string) ( $providers[ $provider ]['default'] ?? '' );
		}

		if ( '' === $model ) {
			return new \WP_Error(
				'aicbio_invalid_embedding_model',
				__( 'Choose a valid embedding model.', 'chatquip' )
			);
		}

		$core    = self::uses_core_embeddings();
		$api_key = $core ? '' : Api_Key_Store::get( Knowledge::EMBEDDING_KEY_PREFIX . $provider );

		if ( ! $core && '' === $api_key ) {
			return new \WP_Error(
				'aicbio_no_embedding_key',
				sprintf(
					/* translators: %s: embedding provider name. */
					__( 'Save an embedding API key for %s before retrieving knowledge.', 'chatquip' ),
					(string) ( $providers[ $provider ]['label'] ?? $provider )
				)
			);
		}

		$vectors = self::embed_batch( array( $text ), $provider, $model, $api_key, 'RETRIEVAL_QUERY' );

		if ( is_wp_error( $vectors ) ) {
			return $vectors;
		}

		if ( empty( $vectors[0] ) || ! is_array( $vectors[0] ) ) {
			return new \WP_Error(
				'aicbio_embedding_empty_vector',
				__( 'The embedding provider returned an empty query vector.', 'chatquip' )
			);
		}

		return $vectors[0];
	}

	/**
	 * Extract and chunk documents for a text-based Pinecone document index.
	 *
	 * Use this when Pinecone handles embeddings server-side (integrated
	 * embedding) or the index only uses full-text search. No embedding provider
	 * or API key is required.
	 *
	 * @param callable|null $on_batch Optional callback receiving each document batch.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function extract_only( ?callable $on_batch = null ): array|\WP_Error {
		$files = Knowledge::get_files( true );

		if ( ! $files ) {
			return new \WP_Error(
				'aicbio_no_files',
				__( 'Upload at least one document before storing documents.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$log_name           = self::new_log_name();
		self::$log_buffer   = '';

		$max_chunks = max( 1, (int) apply_filters( 'aicbio_embeddings_max_chunks', self::DEFAULT_MAX_CHUNKS ) );
		$max_text   = max( 1000, (int) apply_filters( 'aicbio_embeddings_max_text_chars', self::DEFAULT_MAX_TEXT_CHARS ) );

		$total_chunks  = 0;
		$stored        = 0;
		$success_files = 0;
		$errors        = array();
		$preview_lines = array();
		$truncated     = false;

		self::write( "ChatQuip – AI Website Assistant text document extraction\n" );
		self::write( 'Generated: ' . gmdate( 'c' ) . "\n" );
		self::write( "Mode: Pinecone text documents (integrated embedding or full-text search)\n" );
		self::write( 'Files selected: ' . count( $files ) . "\n" );
		self::write( str_repeat( '-', 72 ) . "\n\n" );

		foreach ( $files as $file ) {
			if ( $total_chunks >= $max_chunks ) {
				$truncated = true;
				self::write( "Run chunk limit reached. Increase aicbio_embeddings_max_chunks to process more.\n" );
				break;
			}

			$name = (string) ( $file['name'] ?? 'document' );
			$path = Knowledge::file_path( $file );

			self::write( 'File: ' . $name . "\n" );

			if ( is_wp_error( $path ) || '' === $path || ! is_readable( $path ) ) {
				$message = is_wp_error( $path )
					? $path->get_error_message()
					: __( 'The uploaded file could not be found.', 'chatquip' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			$text = self::extract_text( $path, $file );
			Knowledge::cleanup_temp_path( $path );

			if ( is_wp_error( $text ) ) {
				$message = self::safe_error( $text->get_error_message(), '' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			$text = self::normalize_text( $text );

			if ( '' === $text ) {
				$message = __( 'No readable text was found in this document.', 'chatquip' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			if ( self::text_length( $text ) > $max_text ) {
				$text      = self::text_substr( $text, 0, $max_text );
				$truncated = true;
				self::write( 'Note: text truncated to ' . $max_text . " characters.\n" );
			}

			$chunks = self::chunk_text( $text );

			if ( ! $chunks ) {
				$message = __( 'The document did not produce any text chunks.', 'chatquip' );
				self::write( 'Status: FAILED' . "\n" );
				self::write( 'Error: ' . $message . "\n\n" );
				$errors[] = array(
					'file'    => $name,
					'message' => $message,
				);
				continue;
			}

			$remaining = $max_chunks - $total_chunks;

			if ( count( $chunks ) > $remaining ) {
				$chunks    = array_slice( $chunks, 0, $remaining );
				$truncated = true;
				self::write( "Note: stopped at the per-run chunk limit.\n" );
			}

			self::write( 'Chunks: ' . count( $chunks ) . "\n\n" );
			self::write( 'First chunk preview: ' . self::text_substr( $chunks[0], 0, 300 ) . "\n\n" );

			$file_failed  = false;
			$file_chunks  = 0;
			$batch_items  = array();

			foreach ( $chunks as $chunk ) {
				$line = sprintf(
					'%1$s | chunk %2$d | chars=%3$d ~tokens=%4$d',
					$name,
					$file_chunks,
					self::text_length( $chunk ),
					(int) ceil( self::text_length( $chunk ) / 4 )
				);

				self::write( '[chunk ' . $file_chunks . '] chars=' . self::text_length( $chunk ) . ' ~tokens=' . (int) ceil( self::text_length( $chunk ) / 4 ) . "\n" );
				self::write( 'text: ' . self::text_substr( $chunk, 0, 300 ) . "\n\n" );

				$batch_items[] = array(
					'file'    => $name,
					'file_id' => (string) ( $file['id'] ?? '' ),
					'chunk'   => $file_chunks,
					'text'    => $chunk,
				);

				if ( count( $preview_lines ) < 20 ) {
					$preview_lines[] = $line;
				}

				++$file_chunks;
				++$total_chunks;

				if ( is_callable( $on_batch ) && count( $batch_items ) >= self::batch_size() ) {
					$callback_result = $on_batch( $batch_items, 'pinecone', 'integrated' );

					if ( is_wp_error( $callback_result ) ) {
						$message = self::safe_error( $callback_result->get_error_message(), '' );
						self::write( 'Store: FAILED' . "\n" );
						self::write( 'Error: ' . $message . "\n\n" );
						$errors[]    = array(
							'file'    => $name,
							'message' => $message,
						);
						$file_failed = true;
						break;
					}

					$stored_count = is_array( $callback_result ) && isset( $callback_result['stored'] )
						? (int) $callback_result['stored']
						: count( $batch_items );

					$stored += $stored_count;
					self::write( 'Store: OK (' . $stored_count . " documents)\n\n" );
					$batch_items = array();
				}
			}

			if ( ! $file_failed && is_callable( $on_batch ) && $batch_items ) {
				$callback_result = $on_batch( $batch_items, 'pinecone', 'integrated' );

				if ( is_wp_error( $callback_result ) ) {
					$message = self::safe_error( $callback_result->get_error_message(), '' );
					self::write( 'Store: FAILED' . "\n" );
					self::write( 'Error: ' . $message . "\n\n" );
					$errors[]    = array(
						'file'    => $name,
						'message' => $message,
					);
					$file_failed = true;
				} else {
					$stored_count = is_array( $callback_result ) && isset( $callback_result['stored'] )
						? (int) $callback_result['stored']
						: count( $batch_items );

					$stored += $stored_count;
					self::write( 'Store: OK (' . $stored_count . " documents)\n\n" );
				}
			}

			if ( $file_failed ) {
				continue;
			}

			if ( $file_chunks > 0 ) {
				++$success_files;
				self::write( 'Status: OK' . "\n" );
				self::write( 'Documents: ' . $file_chunks . "\n\n" );
			}
		}

		self::write( str_repeat( '=', 72 ) . "\n" );
		self::write( "Summary\n" );
		self::write( 'Files processed: ' . $success_files . '/' . count( $files ) . "\n" );
		self::write( 'Chunks processed: ' . $total_chunks . "\n" );
		self::write( 'Documents stored: ' . $stored . "\n" );
		self::write( 'Errors: ' . count( $errors ) . "\n" );
		self::write( 'Truncated: ' . ( $truncated ? 'yes' : 'no' ) . "\n" );

		$log_content = self::$log_buffer;
		self::save_log( $log_name, $log_content );
		self::$log_buffer = '';

		$filename = $log_name;
		$size     = strlen( $log_content );

		return array(
			'provider'   => 'pinecone',
			'model'      => 'integrated',
			'files'      => $success_files,
			'filesTotal' => count( $files ),
			'chunks'     => $total_chunks,
			'embeddings' => 0,
			'stored'     => $stored,
			'dimensions' => 0,
			'errors'     => $errors,
			'truncated'  => $truncated,
			'log'        => $filename,
			'logPath'    => $filename,
			'logSize'    => size_format( $size ),
			'preview'    => implode( "\n", $preview_lines ),
			'finishedAt' => gmdate( 'c' ),
		);
	}

	/**
	 * Read a generated embedding log.
	 *
	 * @param string $file Log filename.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function read_log( string $file ): array|\WP_Error {
		$file = sanitize_file_name( $file );

		if ( ! preg_match( '/^' . preg_quote( self::LOG_PREFIX, '/' ) . '[a-z0-9.\-]+\.log$/i', $file ) ) {
			return new \WP_Error(
				'aicbio_log_invalid',
				__( 'Invalid log filename.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$content = get_option( self::LOG_OPTION_PREFIX . $file, '' );

		if ( ! is_string( $content ) || '' === $content ) {
			return new \WP_Error(
				'aicbio_log_not_found',
				__( 'The embedding log could not be found.', 'chatquip' ),
				array( 'status' => 404 )
			);
		}

		$size      = strlen( $content );
		$truncated = $size > self::LOG_READ_LIMIT;

		if ( $truncated ) {
			$content = substr( $content, 0, self::LOG_READ_LIMIT );
		}

		return array(
			'file'      => $file,
			'content'   => $content,
			'size'      => size_format( $size ),
			'truncated' => $truncated,
		);
	}

	/**
	 * Extract text from an uploaded document.
	 *
	 * @param string               $path Absolute path.
	 * @param array<string, mixed> $file Document metadata.
	 * @return string|\WP_Error
	 */
	private static function extract_text( string $path, array $file ): string|\WP_Error {
		/**
		 * Filter extracted document text before embeddings are generated.
		 *
		 * Return a string to replace the built-in extractor, for example to add
		 * PDF or OCR support.
		 *
		 * @param string|null          $text Extracted text, or null to use the built-in extractor.
		 * @param string               $path Absolute file path.
		 * @param array<string, mixed> $file Document metadata.
		 */
		$custom = apply_filters( 'aicbio_knowledge_extract_text', null, $path, $file );

		if ( is_string( $custom ) ) {
			return $custom;
		}

		$extension = strtolower( (string) ( $file['extension'] ?? pathinfo( $path, PATHINFO_EXTENSION ) ) );

		switch ( $extension ) {
			case 'txt':
			case 'md':
			case 'csv':
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
				$text = file_get_contents( $path );

				if ( false === $text ) {
					return new \WP_Error(
						'aicbio_text_unreadable',
						__( 'The document could not be read.', 'chatquip' )
					);
				}

				return $text;

			case 'docx':
				return self::extract_docx( $path );

			case 'pdf':
				return self::extract_pdf( $path );

			default:
				return new \WP_Error(
					'aicbio_unsupported_document',
					__( 'This document type cannot be embedded yet.', 'chatquip' )
				);
		}
	}

	/**
	 * Extract text from a DOCX document.
	 *
	 * @param string $path Absolute path.
	 * @return string|\WP_Error
	 */
	private static function extract_docx( string $path ): string|\WP_Error {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error(
				'aicbio_zip_missing',
				__( 'The ZIP extension is required to read DOCX files.', 'chatquip' )
			);
		}

		if ( ! class_exists( 'DOMDocument' ) || ! class_exists( 'DOMXPath' ) ) {
			return new \WP_Error(
				'aicbio_dom_missing',
				__( 'The DOM extension is required to read DOCX files.', 'chatquip' )
			);
		}

		$zip = new \ZipArchive();

		if ( true !== $zip->open( $path ) ) {
			return new \WP_Error(
				'aicbio_docx_unreadable',
				__( 'The DOCX file could not be opened.', 'chatquip' )
			);
		}

		$stat = $zip->statName( 'word/document.xml' );

		if ( ! is_array( $stat ) || (int) ( $stat['size'] ?? 0 ) > 20 * MB_IN_BYTES ) {
			$zip->close();

			return new \WP_Error(
				'aicbio_docx_too_large',
				__( 'The DOCX document contains too much XML data to process.', 'chatquip' )
			);
		}

		$xml = $zip->getFromName( 'word/document.xml' );
		$zip->close();

		if ( ! is_string( $xml ) || '' === $xml ) {
			return new \WP_Error(
				'aicbio_docx_empty',
				__( 'The DOCX document does not contain readable text.', 'chatquip' )
			);
		}

		$dom                     = new \DOMDocument();
		$previous_errors         = libxml_use_internal_errors( true );
		$loaded                  = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_errors );

		if ( ! $loaded ) {
			return new \WP_Error(
				'aicbio_docx_invalid',
				__( 'The DOCX document could not be parsed.', 'chatquip' )
			);
		}

		$xpath = new \DOMXPath( $dom );
		$xpath->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
		$nodes = $xpath->query( '//w:p' );

		if ( false === $nodes ) {
			return '';
		}

		$lines = array();

		foreach ( $nodes as $node ) {
			$text = '';

			foreach ( $xpath->query( './/w:t', $node ) as $text_node ) {
				$text .= $text_node->textContent;
			}

			$text = trim( $text );

			if ( '' !== $text ) {
				$lines[] = $text;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Extract text from a PDF document.
	 *
	 * PDFs with a selectable text layer are supported. Scanned PDFs need OCR and
	 * are reported with a clear error instead of being silently indexed empty.
	 *
	 * @param string $path Absolute path.
	 * @return string|\WP_Error
	 */
	private static function extract_pdf( string $path ): string|\WP_Error {
		if ( ! class_exists( '\\Smalot\\PdfParser\\Parser' ) ) {
			return new \WP_Error(
				'aicbio_pdf_parser_missing',
				__( 'PDF support requires the bundled PDF parser. Run composer install in the plugin directory, or upload a TXT, Markdown, CSV or DOCX file.', 'chatquip' )
			);
		}

		try {
			$parser = new \Smalot\PdfParser\Parser();
			$pdf    = $parser->parseFile( $path );

			if ( count( $pdf->getPages() ) > 500 ) {
				return new \WP_Error(
					'aicbio_pdf_too_many_pages',
					__( 'The PDF has more than 500 pages and is too large to embed in one run.', 'chatquip' )
				);
			}

			$text = $pdf->getText();

			if ( ! is_string( $text ) || '' === trim( $text ) ) {
				return new \WP_Error(
					'aicbio_pdf_no_text',
					__( 'No selectable text was found in this PDF. It may be a scanned image; OCR is required before it can be embedded.', 'chatquip' )
				);
			}

			return $text;
		} catch ( \Throwable $error ) {
			return new \WP_Error(
				'aicbio_pdf_unreadable',
				__( 'The PDF could not be read. It may be encrypted, corrupted or password-protected.', 'chatquip' )
			);
		}
	}

	/**
	 * Normalize extracted text.
	 *
	 * @param string $text Raw text.
	 */
	private static function normalize_text( string $text ): string {
		$text = wp_check_invalid_utf8( $text, true );
		$text = is_string( $text ) ? $text : '';
		$text = str_replace( array( "\r\n", "\r", "\f" ), "\n", $text );
		$text = (string) preg_replace( '/[ \t]+/', ' ', $text );
		$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( $text );
	}

	/**
	 * Split text into overlapping, boundary-aware chunks.
	 *
	 * @param string $text Normalized text.
	 * @return string[]
	 */
	private static function chunk_text( string $text ): array {
		$size    = max( 200, min( 4000, (int) apply_filters( 'aicbio_embeddings_chunk_size', self::DEFAULT_CHUNK_SIZE ) ) );
		$overlap = max( 0, min( $size - 1, (int) apply_filters( 'aicbio_embeddings_chunk_overlap', self::DEFAULT_CHUNK_OVERLAP ) ) );
		$length  = self::text_length( $text );
		$chunks  = array();
		$start   = 0;
		$guard   = 0;

		while ( $start < $length && $guard < 10000 ) {
			++$guard;

			$end = min( $start + $size, $length );

			if ( $end < $length ) {
				$window    = self::text_substr( $text, $start, $end - $start );
				$min_break = (int) floor( ( $end - $start ) * 0.6 );
				$break     = self::find_break( $window, $min_break );

				if ( $break > 0 ) {
					$end = $start + $break;
				}
			}

			$chunk = trim( self::text_substr( $text, $start, $end - $start ) );

			if ( '' !== $chunk ) {
				$chunks[] = $chunk;
			}

			if ( $end >= $length ) {
				break;
			}

			$next = $end - $overlap;

			if ( $next <= $start ) {
				$next = $end;
			}

			$start = $next;
		}

		return $chunks;
	}

	/**
	 * Find the best natural break near the end of a chunk window.
	 *
	 * @param string $window Text window.
	 * @param int    $min    Minimum break offset.
	 */
	private static function find_break( string $window, int $min ): int {
		$needles = array( "\n\n", "\n", '. ', '? ', '! ', ' ' );
		$best    = 0;

		foreach ( $needles as $needle ) {
			$position = self::text_strrpos( $window, $needle );

			if ( false !== $position && $position >= $min && ( $position + 1 ) > $best ) {
				$best = $position + 1;
			}
		}

		return $best;
	}

	/**
	 * Generate embeddings for one batch of chunks.
	 *
	 * @param string[] $texts   Text chunks.
	 * @param string   $provider Provider ID.
	 * @param string   $model    Model ID.
	 * @param string   $api_key  API key.
	 * @return array<int, float[]>|\WP_Error
	 */
	private static function embed_batch( array $texts, string $provider, string $model, string $api_key, string $task_type = 'RETRIEVAL_DOCUMENT' ): array|\WP_Error {
		if ( self::uses_core_embeddings() ) {
			return self::embed_core( $texts, $provider, $model );
		}

		if ( 'openai' === $provider ) {
			return self::embed_openai( $texts, $model, $api_key );
		}

		if ( 'gemini' === $provider ) {
			return self::embed_gemini( $texts, $model, $api_key, $task_type );
		}

		return new \WP_Error(
			'aicbio_embedding_provider_unsupported',
			__( 'This embedding provider is not supported.', 'chatquip' )
		);
	}

	/**
	 * Whether core embedding generation is available (WordPress 7.2+).
	 */
	public static function uses_core_embeddings(): bool {
		return function_exists( 'wp_ai_client_embedding' );
	}

	/**
	 * Generate embeddings through the WordPress AI Client.
	 *
	 * @param string[] $texts    Text chunks.
	 * @param string   $provider Plugin embedding provider ID.
	 * @param string   $model    Model ID.
	 * @return array<int, float[]>|\WP_Error
	 */
	private static function embed_core( array $texts, string $provider, string $model ): array|\WP_Error {
		$provider_id = 'gemini' === $provider ? 'google' : $provider;

		try {
			$builder = wp_ai_client_embedding( ...array_values( $texts ) );
			$builder->using_provider_model( $provider_id, $model );
			$result = $builder->generate_embeddings();
		} catch ( \Throwable $e ) {
			return new \WP_Error(
				'aicbio_core_embedding_error',
				__( 'The WordPress AI Client could not generate embeddings. Check the connector configuration and try again.', 'chatquip' )
			);
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! is_array( $result ) || count( $result ) !== count( $texts ) ) {
			return new \WP_Error(
				'aicbio_core_embedding_invalid',
				__( 'The WordPress AI Client returned an unexpected embedding response.', 'chatquip' )
			);
		}

		$vectors = array();

		foreach ( $result as $embedding ) {
			if ( ! is_object( $embedding ) || ! method_exists( $embedding, 'getValues' ) ) {
				return new \WP_Error(
					'aicbio_core_embedding_invalid',
					__( 'The WordPress AI Client returned an invalid embedding vector.', 'chatquip' )
				);
			}

			$values = $embedding->getValues();

			if ( ! is_array( $values ) || ! $values ) {
				return new \WP_Error(
					'aicbio_core_embedding_invalid',
					__( 'The WordPress AI Client returned an empty embedding vector.', 'chatquip' )
				);
			}

			$vectors[] = array_map( 'floatval', array_values( $values ) );
		}

		return $vectors;
	}

	/**
	 * Generate embeddings with OpenAI.
	 *
	 * @param string[] $texts   Text chunks.
	 * @param string   $model   Model ID.
	 * @param string   $api_key API key.
	 * @return array<int, float[]>|\WP_Error
	 */
	private static function embed_openai( array $texts, string $model, string $api_key ): array|\WP_Error {
		$body = array(
			'model' => $model,
			'input' => array_values( $texts ),
		);

		$response = self::post_json(
			'https://api.openai.com/v1/embeddings',
			$body,
			array( 'Authorization' => 'Bearer ' . $api_key ),
			'OpenAI',
			$api_key
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = $response['data'] ?? null;

		if ( ! is_array( $data ) || count( $data ) !== count( $texts ) ) {
			return new \WP_Error(
				'aicbio_openai_embedding_invalid',
				__( 'OpenAI returned an unexpected embedding response.', 'chatquip' )
			);
		}

		usort(
			$data,
			static function ( array $a, array $b ): int {
				return (int) ( $a['index'] ?? 0 ) <=> (int) ( $b['index'] ?? 0 );
			}
		);

		return self::vectors_from( $data, 'embedding', $api_key, 'OpenAI' );
	}

	/**
	 * Generate embeddings with Google Gemini.
	 *
	 * @param string[] $texts     Text chunks.
	 * @param string   $model     Model ID.
	 * @param string   $api_key   API key.
	 * @param string   $task_type Gemini embedding task type.
	 * @return array<int, float[]>|\WP_Error
	 */
	private static function embed_gemini( array $texts, string $model, string $api_key, string $task_type = 'RETRIEVAL_DOCUMENT' ): array|\WP_Error {
		$requests = array();

		foreach ( $texts as $text ) {
			$requests[] = array(
				'model'    => 'models/' . ltrim( $model, '/' ),
				'content'  => array(
					'parts' => array(
						array( 'text' => $text ),
					),
				),
				'taskType' => $task_type,
			);
		}

		$url = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:batchEmbedContents',
			rawurlencode( ltrim( $model, '/' ) )
		);

		$response = self::post_json(
			$url,
			array( 'requests' => $requests ),
			array( 'x-goog-api-key' => $api_key ),
			'Google Gemini',
			$api_key
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$embeddings = $response['embeddings'] ?? null;

		if ( ! is_array( $embeddings ) || count( $embeddings ) !== count( $texts ) ) {
			return new \WP_Error(
				'aicbio_gemini_embedding_invalid',
				__( 'Google Gemini returned an unexpected embedding response.', 'chatquip' )
			);
		}

		return self::vectors_from( $embeddings, 'values', $api_key, 'Google Gemini' );
	}

	/**
	 * Validate and normalize embedding vectors from a provider response.
	 *
	 * @param array<int, array<string, mixed>> $items   Provider items.
	 * @param string                           $key     Vector key.
	 * @param string                           $api_key API key for redaction.
	 * @param string                           $label   Provider label.
	 * @return array<int, float[]>|\WP_Error
	 */
	private static function vectors_from( array $items, string $key, string $api_key, string $label ): array|\WP_Error {
		$vectors = array();

		foreach ( $items as $item ) {
			$values = is_array( $item ) ? ( $item[ $key ] ?? null ) : null;

			if ( ! is_array( $values ) || ! $values ) {
				return new \WP_Error(
					'aicbio_embedding_empty_vector',
					sprintf(
						/* translators: %s: embedding provider name. */
						__( '%s returned an empty embedding vector.', 'chatquip' ),
						$label
					)
				);
			}

			$vector = array();

			foreach ( $values as $value ) {
				if ( ! is_numeric( $value ) ) {
					return new \WP_Error(
						'aicbio_embedding_invalid_value',
						sprintf(
							/* translators: %s: embedding provider name. */
							__( '%s returned a non-numeric embedding value.', 'chatquip' ),
							$label
						)
					);
				}

				$value = (float) $value;

				if ( ! is_finite( $value ) ) {
					return new \WP_Error(
						'aicbio_embedding_invalid_value',
						sprintf(
							/* translators: %s: embedding provider name. */
							__( '%s returned an invalid embedding value.', 'chatquip' ),
							$label
						)
					);
				}

				$vector[] = $value;
			}

			$vectors[] = $vector;
		}

		return $vectors;
	}

	/**
	 * POST JSON to an embedding provider.
	 *
	 * @param string               $url     Endpoint.
	 * @param array<string, mixed> $body    Request body.
	 * @param array<string, string> $headers Auth headers.
	 * @param string               $label   Provider label.
	 * @param string               $api_key API key for redaction.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function post_json( string $url, array $body, array $headers, string $label, string $api_key ): array|\WP_Error {
		$encoded = wp_json_encode( $body );

		if ( false === $encoded ) {
			return new \WP_Error(
				'aicbio_embedding_encode_error',
				__( 'The embedding request could not be prepared.', 'chatquip' )
			);
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 60,
				'redirection' => 0,
				'headers'     => array_merge(
					array(
						'Accept'       => 'application/json',
						'Content-Type' => 'application/json',
					),
					$headers
				),
				'body'        => $encoded,
				'user-agent'  => 'ChatQuip/' . AICBIO_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'aicbio_embedding_connection',
				sprintf(
					/* translators: %s: embedding provider name. */
					__( '%s could not be reached. Check the site’s outbound connection and try again.', 'chatquip' ),
					$label
				)
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$raw     = (string) wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );

		if ( $status < 200 || $status >= 300 ) {
			$detail = '';

			if ( is_array( $decoded ) ) {
				if ( isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
					$detail = $decoded['error']['message'];
				} elseif ( isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
					$detail = $decoded['message'];
				}
			}

			$detail  = self::safe_error( $detail, $api_key );
			$message = sprintf(
				/* translators: %s: embedding provider name. */
				__( '%s rejected the embedding request.', 'chatquip' ),
				$label
			);

			if ( '' !== $detail ) {
				$message .= ' ' . $detail;
			}

			return new \WP_Error( 'aicbio_embedding_api_error', $message );
		}

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'aicbio_embedding_invalid_response',
				sprintf(
					/* translators: %s: embedding provider name. */
					__( '%s returned an invalid embedding response.', 'chatquip' ),
					$label
				)
			);
		}

		return $decoded;
	}

	/**
	 * Create a new log filename.
	 */
	private static function new_log_name(): string {
		return self::LOG_PREFIX . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 6, false, false ) . '.log';
	}

	/**
	 * Persist a completed log in a non-autoloaded option.
	 *
	 * @param string $name    Log filename.
	 * @param string $content Log content.
	 */
	private static function save_log( string $name, string $content ): void {
		$key = self::LOG_OPTION_PREFIX . $name;

		update_option( $key, $content, false );

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( $key => 'off' ) );
		}

		$index = get_option( self::LOG_INDEX_OPTION, array() );
		$index = is_array( $index ) ? $index : array();

		$index[ $name ] = array(
			'created' => time(),
			'size'    => strlen( $content ),
		);

		update_option( self::LOG_INDEX_OPTION, $index, false );

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( self::LOG_INDEX_OPTION => 'off' ) );
		}

		self::prune_logs();
	}

	/**
	 * Delete one stored log.
	 *
	 * @param string $file Log filename.
	 */
	public static function delete_log( string $file ): bool {
		$file = sanitize_file_name( $file );

		if ( ! preg_match( '/^' . preg_quote( self::LOG_PREFIX, '/' ) . '[a-z0-9.\-]+\.log$/i', $file ) ) {
			return false;
		}

		$deleted = delete_option( self::LOG_OPTION_PREFIX . $file );
		$index   = get_option( self::LOG_INDEX_OPTION, array() );

		if ( is_array( $index ) && isset( $index[ $file ] ) ) {
			unset( $index[ $file ] );
			update_option( self::LOG_INDEX_OPTION, $index, false );
		}

		return $deleted;
	}

	/**
	 * Delete old logs, keeping the most recent set.
	 */
	private static function prune_logs(): void {
		$index = get_option( self::LOG_INDEX_OPTION, array() );

		if ( ! is_array( $index ) || count( $index ) <= self::LOG_RETENTION ) {
			return;
		}

		uasort(
			$index,
			static function ( array $a, array $b ): int {
				return (int) ( $a['created'] ?? 0 ) <=> (int) ( $b['created'] ?? 0 );
			}
		);

		$remove = array_slice( array_keys( $index ), 0, count( $index ) - self::LOG_RETENTION );

		foreach ( $remove as $name ) {
			delete_option( self::LOG_OPTION_PREFIX . $name );
			unset( $index[ $name ] );
		}

		update_option( self::LOG_INDEX_OPTION, $index, false );
	}

	/**
	 * Current batch size.
	 */
	private static function batch_size(): int {
		$size = (int) apply_filters( 'aicbio_embeddings_batch_size', self::DEFAULT_BATCH_SIZE );

		return max( 1, min( 64, $size ) );
	}

	/**
	 * Compute an L2 norm for logging.
	 *
	 * @param float[] $vector Embedding vector.
	 */
	private static function norm( array $vector ): float {
		$sum = 0.0;

		foreach ( $vector as $value ) {
			$sum += (float) $value * (float) $value;
		}

		return sqrt( $sum );
	}

	/**
	 * Redact credentials from an error message.
	 *
	 * @param string $message Error text.
	 * @param string $api_key API key.
	 */
	private static function safe_error( string $message, string $api_key ): string {
		$message = wp_strip_all_tags( $message );

		if ( '' !== $api_key ) {
			$message = str_replace( $api_key, '[redacted]', $message );
		}

		$message = (string) preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [redacted]', $message );
		$message = (string) preg_replace( '/\b(?:sk-[A-Za-z0-9*._\-]+|pc-[A-Za-z0-9*._\-]+|AIza[A-Za-z0-9*._\-]+)/i', '[redacted]', $message );
		$message = (string) preg_replace( '/\s+/', ' ', $message );

		return self::text_substr( trim( $message ), 0, 300 );
	}

	/**
	 * JSON encode a value for a log line.
	 *
	 * @param mixed $value Value.
	 */
	private static function json( mixed $value ): string {
		$encoded = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return is_string( $encoded ) ? $encoded : 'null';
	}

	/**
	 * Write a line to the log.
	 *
	 * @param string $text Text.
	 */
	private static function write( string $text ): void {
		self::$log_buffer .= $text;
	}

	/**
	 * Multibyte-safe length.
	 *
	 * @param string $text Text.
	 */
	private static function text_length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	/**
	 * Multibyte-safe substring.
	 *
	 * @param string $text   Text.
	 * @param int    $start  Start.
	 * @param int    $length Length.
	 */
	private static function text_substr( string $text, int $start, int $length ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, $start, $length );
		}

		return substr( $text, $start, $length );
	}

	/**
	 * Multibyte-safe reverse string position.
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return int|false
	 */
	private static function text_strrpos( string $haystack, string $needle ): int|false {
		if ( function_exists( 'mb_strrpos' ) ) {
			return mb_strrpos( $haystack, $needle );
		}

		return strrpos( $haystack, $needle );
	}
}
