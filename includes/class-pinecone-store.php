<?php
/**
 * Pinecone document storage.
 *
 * Generates embeddings with the configured provider when a document index
 * declares a dense_vector field, then upserts every chunk as a document through
 * the Pinecone Documents API. Indexes that use integrated embedding or
 * full-text search receive the chunk text without an embedding provider. The
 * embedding log is reused so each stored batch is visible alongside the
 * generated vectors.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Stores knowledge chunks as documents in Pinecone.
 */
final class Pinecone_Store {

	/**
	 * Pinecone control-plane base URL.
	 */
	private const API_BASE = 'https://api.pinecone.io';

	/**
	 * Pinecone API version.
	 */
	private const API_VERSION = '2026-07';

	/**
	 * Generate embeddings when needed and upsert documents into Pinecone.
	 *
	 * @param string $provider   Optional provider override.
	 * @param string $model      Optional model override.
	 * @param string $index_name Optional index name override.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function store( string $provider = '', string $model = '', string $index_name = '' ): array|\WP_Error {
		$context = self::index_context( $index_name );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$on_batch = static function ( array $items, string $used_provider, string $used_model ) use ( $context ) {
			return self::upsert_documents( $items, $context, $used_provider, $used_model );
		};

		$result = 'text' === $context['mode']
			? Knowledge_Embeddings::extract_only( $on_batch )
			: Knowledge_Embeddings::generate( $provider, $model, $on_batch );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array_merge(
			$result,
			array(
				'index'          => $context['index'],
				'indexHost'      => $context['host'],
				'namespace'      => $context['namespace'],
				'mode'           => $context['mode'],
				'vectorField'    => $context['vector_field'],
				'textField'      => $context['text_field'],
				'textFields'     => $context['text_fields'],
				'titleField'     => $context['title_field'],
				'indexDimension' => $context['dimension'],
				'metric'         => $context['metric'],
				'stored'         => (int) ( $result['stored'] ?? 0 ),
			)
		);
	}

	/**
	 * Resolve the configured index, credentials and document schema.
	 *
	 * @param string $index_name Optional index name override.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function index_context( string $index_name = '' ): array|\WP_Error {
		$settings   = Settings::get();
		$index_name = self::normalize_index_name( $index_name );

		if ( '' === $index_name ) {
			$index_name = self::normalize_index_name( (string) ( $settings['knowledge_pinecone_index'] ?? '' ) );
		}

		if ( '' === $index_name ) {
			return new \WP_Error(
				'aicbio_no_pinecone_index',
				__( 'Save a Pinecone index name before using the knowledge base.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$api_key = Api_Key_Store::get( Knowledge::PINECONE_KEY );

		if ( '' === $api_key ) {
			return new \WP_Error(
				'aicbio_no_pinecone_key',
				__( 'Save a Pinecone API key before using the knowledge base.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$cache_key = 'aicbio_pinecone_ctx_' . md5( $index_name . '|' . home_url( '/' ) );

		/**
		 * Filter how long a resolved Pinecone index context is cached.
		 *
		 * The cached value contains the index host, schema and namespace, never
		 * the API key. Return 0 to disable caching.
		 *
		 * @param int    $ttl        Cache lifetime in seconds.
		 * @param string $index_name Pinecone index name.
		 */
		$cache_ttl = (int) apply_filters( 'aicbio_pinecone_context_ttl', 5 * MINUTE_IN_SECONDS, $index_name );

		if ( $cache_ttl > 0 ) {
			$cached = get_transient( $cache_key );

			if ( is_array( $cached ) && isset( $cached['host'], $cached['mode'], $cached['namespace'] ) ) {
				$cached['api_key'] = $api_key;

				return $cached;
			}
		}

		$index = self::describe_index( $index_name, $api_key );

		if ( is_wp_error( $index ) ) {
			return $index;
		}

		$host = self::normalize_host( (string) ( $index['host'] ?? '' ) );

		if ( '' === $host ) {
			return new \WP_Error(
				'aicbio_pinecone_host_missing',
				__( 'Pinecone did not return an index host. Check that the index is ready in Pinecone.', 'chatquip' ),
				array( 'status' => 502 )
			);
		}

		$target = self::resolve_target( $index );

		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$context = array(
			'index'            => $index_name,
			'host'             => $host,
			'namespace'        => self::namespace_name(),
			'mode'             => $target['mode'],
			'vector_field'     => $target['vector_field'],
			'text_field'       => $target['text_field'],
			'text_fields'      => $target['text_fields'],
			'embed_fields'     => $target['embed_fields'],
			'full_text_fields' => $target['full_text_fields'],
			'title_field'      => $target['title_field'],
			'dimension'        => $target['dimension'],
			'metric'           => $target['metric'],
			'embedding_model'  => $target['embedding_model'],
		);

		if ( $cache_ttl > 0 ) {
			set_transient( $cache_key, $context, $cache_ttl );
		}

		$context['api_key'] = $api_key;

		return $context;
	}

	/**
	 * Search the configured index for documents relevant to a query.
	 *
	 * Dense indexes use a query vector generated with the configured embedding
	 * provider. Integrated-embedding indexes let Pinecone embed the query text,
	 * and full-text indexes use BM25 scoring.
	 *
	 * @param string $query      Visitor question.
	 * @param int    $top_k      Number of matches to request.
	 * @param string $index_name Optional index name override.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function search( string $query, int $top_k = 0, string $index_name = '' ): array|\WP_Error {
		$query = trim( $query );

		if ( '' === $query ) {
			return new \WP_Error(
				'aicbio_empty_query',
				__( 'The search query is empty.', 'chatquip' )
			);
		}

		$context = self::index_context( $index_name );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$top_k = $top_k > 0 ? $top_k : 5;

		/**
		 * Filter the number of knowledge matches requested from Pinecone.
		 *
		 * @param int                  $top_k   Number of matches.
		 * @param array<string, mixed> $context Index context.
		 */
		$top_k = (int) apply_filters( 'aicbio_pinecone_search_top_k', $top_k, $context );
		$top_k = max( 1, min( 50, $top_k ) );

		if ( '' !== $context['vector_field'] ) {
			$vector = Knowledge_Embeddings::embed_query( $query );

			if ( is_wp_error( $vector ) ) {
				return $vector;
			}

			$dimension = (int) $context['dimension'];

			if ( $dimension > 0 && count( $vector ) !== $dimension ) {
				return new \WP_Error(
					'aicbio_pinecone_dimension_mismatch',
					sprintf(
						/* translators: 1: Pinecone index dimensions, 2: embedding dimensions. */
						__( 'The Pinecone index expects %1$d-dimensional vectors, but the embedding model returned %2$d. Choose an embedding model that matches the index, or reindex the documents.', 'chatquip' ),
						$dimension,
						count( $vector )
					)
				);
			}

			$score_by   = array(
				array(
					'type'   => 'dense_vector',
					'fields' => array( $context['vector_field'] ),
					'values' => array_values( array_map( 'floatval', $vector ) ),
				),
			);
			$search_mode = 'dense';
		} elseif ( ! empty( $context['embed_fields'] ) ) {
			$score_by    = array(
				array(
					'type'   => 'embed',
					'fields' => array_values( $context['embed_fields'] ),
					'query'  => $query,
				),
			);
			$search_mode = 'embed';
		} else {
			$full_text_fields = isset( $context['full_text_fields'] ) && is_array( $context['full_text_fields'] )
				? array_values( array_filter( array_map( 'strval', $context['full_text_fields'] ) ) )
				: array();
			$title_field      = (string) ( $context['title_field'] ?? '' );
			$candidates       = array_values( array_diff( $full_text_fields, array( $title_field ) ) );
			$fields           = $candidates ? $candidates : $full_text_fields;

			if ( ! $fields ) {
				$fields = array_values( array_filter( array( (string) $context['text_field'] ) ) );
			}

			$score_by    = array(
				array(
					'type'   => 'text',
					'fields' => $fields,
					'query'  => $query,
				),
			);
			$search_mode = 'text';
		}

		$include_fields = self::search_fields( $context );
		$url            = 'https://' . $context['host'] . '/namespaces/' . rawurlencode( (string) $context['namespace'] ) . '/documents/search';

		$response = self::request(
			'POST',
			$url,
			(string) $context['api_key'],
			array(
				'score_by'       => $score_by,
				'top_k'          => $top_k,
				'include_fields' => $include_fields,
			),
			20
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$raw_matches = isset( $response['matches'] ) && is_array( $response['matches'] )
			? $response['matches']
			: array();
		$matches     = array();
		$seen        = array();

		foreach ( $raw_matches as $match ) {
			if ( ! is_array( $match ) ) {
				continue;
			}

			$text = self::match_text( $match, $context );

			if ( '' === $text ) {
				continue;
			}

			$key = md5( self::normalize_match_text( $text ) );

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;

			$matches[] = array(
				'id'     => (string) ( $match['_id'] ?? '' ),
				'score'  => (float) ( $match['_score'] ?? 0 ),
				'text'   => $text,
				'title'  => self::match_title( $match, $context ),
				'source' => (string) ( $match['aicbio_source'] ?? '' ),
				'chunk'  => isset( $match['aicbio_chunk'] ) ? (int) $match['aicbio_chunk'] : null,
			);
		}

		return array(
			'index'     => $context['index'],
			'namespace' => $context['namespace'],
			'mode'      => $search_mode,
			'matches'   => $matches,
		);
	}

	/**
	 * Fields requested from a Pinecone search response.
	 *
	 * @param array<string, mixed> $context Index context.
	 * @return string[]
	 */
	private static function search_fields( array $context ): array {
		$fields = array_merge(
			isset( $context['text_fields'] ) && is_array( $context['text_fields'] ) ? $context['text_fields'] : array(),
			isset( $context['full_text_fields'] ) && is_array( $context['full_text_fields'] ) ? $context['full_text_fields'] : array(),
			array(
				'aicbio_text',
				'aicbio_source',
				'aicbio_chunk',
				'aicbio_document_id',
				(string) ( $context['title_field'] ?? '' ),
			)
		);

		$fields = array_values( array_unique( array_filter( array_map( 'strval', $fields ) ) ) );

		/**
		 * Filter the document fields returned by a knowledge search.
		 *
		 * @param string[]             $fields  Field names.
		 * @param array<string, mixed> $context Index context.
		 */
		return (array) apply_filters( 'aicbio_pinecone_search_fields', $fields, $context );
	}

	/**
	 * Extract display text from one search match.
	 *
	 * @param array<string, mixed> $match   Search match.
	 * @param array<string, mixed> $context Index context.
	 */
	private static function match_text( array $match, array $context ): string {
		$fields = array_merge(
			isset( $context['text_fields'] ) && is_array( $context['text_fields'] ) ? $context['text_fields'] : array(),
			array( 'aicbio_text' ),
			isset( $context['full_text_fields'] ) && is_array( $context['full_text_fields'] ) ? $context['full_text_fields'] : array()
		);

		foreach ( array_unique( array_filter( array_map( 'strval', $fields ) ) ) as $field ) {
			if ( isset( $match[ $field ] ) && is_string( $match[ $field ] ) && '' !== trim( $match[ $field ] ) ) {
				return trim( $match[ $field ] );
			}
		}

		return '';
	}

	/**
	 * Extract a display title from one search match.
	 *
	 * @param array<string, mixed> $match   Search match.
	 * @param array<string, mixed> $context Index context.
	 */
	private static function match_title( array $match, array $context ): string {
		$title_field = (string) ( $context['title_field'] ?? '' );

		if ( '' !== $title_field && isset( $match[ $title_field ] ) && is_string( $match[ $title_field ] ) ) {
			return trim( $match[ $title_field ] );
		}

		if ( isset( $match['aicbio_source'] ) && is_string( $match['aicbio_source'] ) ) {
			return trim( $match['aicbio_source'] );
		}

		return '';
	}

	/**
	 * Normalize text for duplicate detection.
	 *
	 * @param string $text Match text.
	 */
	private static function normalize_match_text( string $text ): string {
		$text = (string) preg_replace( '/\s+/', ' ', $text );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}

	/**
	 * Resolve the document schema of a Pinecone index.
	 *
	 * Only document indexes are supported. Legacy vector indexes (served by the
	 * Vectors API) and legacy integrated indexes (served by the Records API) are
	 * rejected with a migration hint.
	 *
	 * @param array<string, mixed> $index Describe-index response.
	 * @return array{mode: string, vector_field: string, text_field: string, text_fields: string[], embed_fields: string[], full_text_fields: string[], title_field: string, dimension: int, metric: string, embedding_model: string}|\WP_Error
	 */
	private static function resolve_target( array $index ): array|\WP_Error {
		$fields = isset( $index['schema']['fields'] ) && is_array( $index['schema']['fields'] )
			? $index['schema']['fields']
			: array();

		if ( ! $fields ) {
			return new \WP_Error(
				'aicbio_pinecone_legacy_index',
				__( 'This Pinecone index does not have a document schema. Create a document index and move your data before storing documents.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$legacy            = false;
		$vector_field      = '';
		$dimension         = 0;
		$metric            = '';
		$embedding_model   = '';
		$embed_fields      = array();
		$full_text_fields  = array();
		$searchable_fields = array();

		foreach ( $fields as $name => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$name = (string) $name;
			$type = (string) ( $field['type'] ?? '' );

			if ( '_values' === $name || '_sparse_values' === $name || 'semantic_text' === $type ) {
				$legacy = true;
				continue;
			}

			if ( 'dense_vector' === $type ) {
				$vector_field = $name;
				$dimension    = (int) ( $field['dimension'] ?? 0 );
				$metric       = (string) ( $field['metric'] ?? '' );
				continue;
			}

			if ( 'sparse_vector' === $type ) {
				// The plugin cannot generate sparse vectors. It is an optional
				// field when the schema also has text or a dense vector field.
				continue;
			}

			if ( 'string' !== $type ) {
				continue;
			}

			$has_embed        = isset( $field['embed'] ) && is_array( $field['embed'] );
			$has_sparse_embed = isset( $field['sparse_embed'] ) && is_array( $field['sparse_embed'] );
			$has_full_text    = isset( $field['full_text_search'] ) && is_array( $field['full_text_search'] );

			if ( $has_embed || $has_sparse_embed ) {
				$embed_fields[] = $name;

				if ( $has_embed ) {
					if ( $dimension <= 0 && isset( $field['embed']['dimension'] ) ) {
						$dimension = (int) $field['embed']['dimension'];
					}

					if ( '' === $metric && isset( $field['embed']['metric'] ) ) {
						$metric = (string) $field['embed']['metric'];
					}

					if ( '' === $embedding_model && isset( $field['embed']['model'] ) ) {
						$embedding_model = (string) $field['embed']['model'];
					}
				}

				if ( $has_sparse_embed && '' === $embedding_model && isset( $field['sparse_embed']['model'] ) ) {
					$embedding_model = (string) $field['sparse_embed']['model'];
				}
			}

			if ( $has_full_text || $has_embed || $has_sparse_embed ) {
				$searchable_fields[] = $name;
			}

			if ( $has_full_text ) {
				$full_text_fields[] = $name;
			}
		}

		if ( $legacy ) {
			return new \WP_Error(
				'aicbio_pinecone_legacy_index',
				__( 'This Pinecone index uses the legacy Vectors API or Records API. Create a document index with a schema, move the data to it, and update the index name before storing documents.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		if ( '' === $vector_field && ! $embed_fields && ! $searchable_fields ) {
			return new \WP_Error(
				'aicbio_pinecone_unsupported_schema',
				__( 'This Pinecone document index has no supported fields. Declare a searchable string field (full-text search, integrated embedding, or sparse embedding) or a dense_vector field in the index schema.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$mode = '' === $vector_field ? 'text' : 'dense';

		if ( 'text' === $mode ) {
			// Fill text fields that are searchable but not embedded first, so a
			// dedicated full-text field receives the chunk text in addition to
			// every required integrated-embedding field.
			$primary_candidates = array_values( array_diff( $searchable_fields, $embed_fields, array( 'title' ) ) );
			$text_field         = self::pick_text_field( $primary_candidates );

			if ( '' === $text_field ) {
				$text_field = self::pick_text_field( $embed_fields );
			}

			if ( '' === $text_field ) {
				$text_field = self::pick_text_field( $searchable_fields );
			}
		} else {
			$text_field = self::pick_text_field(
				array_values( array_diff( $searchable_fields, array( 'title' ) ) )
			);
		}

		if ( 'text' === $mode && '' === $text_field ) {
			return new \WP_Error(
				'aicbio_pinecone_unsupported_schema',
				__( 'This Pinecone document index has no string field for the chunk text. Add a string field with integrated embedding or full-text search, or a dense_vector field for external embeddings.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$text_fields = array_values( array_unique( array_filter( array_merge( $embed_fields, array( $text_field ) ) ) ) );
		$title_field = self::pick_title_field( $fields, $text_fields );

		return array(
			'mode'            => $mode,
			'vector_field'    => $vector_field,
			'text_field'      => $text_field,
			'text_fields'     => $text_fields,
			'embed_fields'    => array_values( array_unique( $embed_fields ) ),
			'full_text_fields' => array_values( array_unique( $full_text_fields ) ),
			'title_field'     => $title_field,
			'dimension'       => $dimension,
			'metric'          => $metric,
			'embedding_model' => $embedding_model,
		);
	}

	/**
	 * Pick the schema field that should receive chunk text.
	 *
	 * @param string[] $candidates Field names eligible to receive text.
	 */
	private static function pick_text_field( array $candidates ): string {
		$preferred = array( 'chunk_text', 'text', 'body', 'content', 'description' );

		foreach ( $preferred as $name ) {
			if ( in_array( $name, $candidates, true ) ) {
				return $name;
			}
		}

		return $candidates ? (string) reset( $candidates ) : '';
	}

	/**
	 * Pick a string field that should receive the document title.
	 *
	 * @param array<string, mixed> $fields      Schema fields.
	 * @param string[]             $text_fields Fields already used for chunk text.
	 */
	private static function pick_title_field( array $fields, array $text_fields ): string {
		$name = 'title';

		if (
			isset( $fields[ $name ] )
			&& is_array( $fields[ $name ] )
			&& 'string' === ( $fields[ $name ]['type'] ?? '' )
			&& ! in_array( $name, $text_fields, true )
		) {
			return $name;
		}

		return '';
	}

	/**
	 * Describe an index and return its host and schema.
	 *
	 * @param string $index_name Index name.
	 * @param string $api_key    Pinecone API key.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function describe_index( string $index_name, string $api_key ): array|\WP_Error {
		$url = self::API_BASE . '/indexes/' . rawurlencode( $index_name );

		$response = self::request( 'GET', $url, $api_key );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['host'] ) ) {
			return new \WP_Error(
				'aicbio_pinecone_host_missing',
				__( 'Pinecone did not return an index host. Check that the index is ready in Pinecone.', 'chatquip' ),
				array( 'status' => 502 )
			);
		}

		if ( isset( $response['status']['ready'] ) && false === $response['status']['ready'] ) {
			return new \WP_Error(
				'aicbio_pinecone_not_ready',
				__( 'The Pinecone index is not ready yet. Wait for it to finish initializing and try again.', 'chatquip' ),
				array( 'status' => 409 )
			);
		}

		return $response;
	}

	/**
	 * Upsert one batch of documents into Pinecone.
	 *
	 * @param array<int, array<string, mixed>> $items    Generated chunk items.
	 * @param array<string, mixed>             $context  Index context.
	 * @param string                           $provider Provider used for external embeddings.
	 * @param string                           $model    Model used for external embeddings.
	 * @return array{stored: int}|\WP_Error
	 */
	private static function upsert_documents( array $items, array $context, string $provider, string $model ): array|\WP_Error {
		if ( ! $items ) {
			return array( 'stored' => 0 );
		}

		$expected_dimension = (int) ( $context['dimension'] ?? 0 );
		$vector_field       = (string) ( $context['vector_field'] ?? '' );
		$text_fields        = isset( $context['text_fields'] ) && is_array( $context['text_fields'] )
			? array_values( array_filter( array_map( 'strval', $context['text_fields'] ) ) )
			: array();
		$title_field        = (string) ( $context['title_field'] ?? '' );
		$mode               = (string) ( $context['mode'] ?? 'dense' );
		$has_vector         = '' !== $vector_field;

		$documents = array();

		foreach ( $items as $item ) {
			$embedding = $has_vector && isset( $item['embedding'] ) && is_array( $item['embedding'] )
				? array_values( array_map( 'floatval', $item['embedding'] ) )
				: array();

			if ( $has_vector && ! $embedding ) {
				return new \WP_Error(
					'aicbio_pinecone_empty_vector',
					__( 'A generated vector was empty and could not be stored.', 'chatquip' )
				);
			}

			if ( $has_vector && $expected_dimension > 0 && count( $embedding ) !== $expected_dimension ) {
				return new \WP_Error(
					'aicbio_pinecone_dimension_mismatch',
					sprintf(
						/* translators: 1: Pinecone index dimensions, 2: embedding dimensions. */
						__( 'The Pinecone index expects %1$d-dimensional vectors, but the embedding model returned %2$d. Create a document index with the matching dense_vector dimension or choose a different model.', 'chatquip' ),
						$expected_dimension,
						count( $embedding )
					)
				);
			}

			[ $document_id, $chunk ] = self::document_identity( $item );
			$text                    = (string) ( $item['text'] ?? '' );
			$document                = array(
				'_id' => $document_id . '#' . $chunk,
			);

			if ( $has_vector ) {
				$document[ $vector_field ] = $embedding;
			}

			foreach ( $text_fields as $text_field ) {
				$document[ $text_field ] = $text;
			}

			if ( ! $text_fields ) {
				// A dense_vector-only document index still needs the chunk text
				// for retrieval and display, so keep it as metadata.
				$document['aicbio_text'] = $text;
			}

			if ( '' !== $title_field ) {
				$title = (string) ( $item['file'] ?? '' );
				$title = (string) preg_replace( '/\.[^.]+$/', '', $title );

				$document[ $title_field ] = '' !== $title ? $title : __( 'Document', 'chatquip' );
			}

			$document['aicbio_document_id'] = $document_id;
			$document['aicbio_source']      = (string) ( $item['file'] ?? '' );
			$document['aicbio_chunk']       = $chunk;
			$document['aicbio_site']        = home_url( '/' );
			$document['aicbio_provider']    = 'text' === $mode ? 'pinecone' : $provider;
			$document['aicbio_model']       = 'text' === $mode
				? ( (string) ( $context['embedding_model'] ?? '' ) ?: 'full_text_search' )
				: $model;

			$documents[] = $document;
		}

		$url = 'https://' . $context['host'] . '/namespaces/' . rawurlencode( (string) $context['namespace'] ) . '/documents/upsert';

		$response = self::request(
			'POST',
			$url,
			(string) $context['api_key'],
			array( 'documents' => $documents )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$stored = (int) ( $response['upserted_count'] ?? 0 );

		if ( $stored !== count( $documents ) ) {
			return new \WP_Error(
				'aicbio_pinecone_partial_upsert',
				sprintf(
					/* translators: 1: documents sent, 2: documents confirmed by Pinecone. */
					__( 'Pinecone confirmed %2$d of %1$d documents. Check the index and try again.', 'chatquip' ),
					count( $documents ),
					$stored
				)
			);
		}

		return array( 'stored' => $stored );
	}

	/**
	 * Build a stable, structured document ID and chunk number.
	 *
	 * IDs follow the `document_id#chunk_number` convention recommended by
	 * Pinecone, so every chunk of a source document shares a readable prefix.
	 *
	 * @param array<string, mixed> $item Generated chunk item.
	 * @return array{0: string, 1: int}
	 */
	private static function document_identity( array $item ): array {
		$file_id = sanitize_text_field( (string) ( $item['file_id'] ?? '' ) );

		if ( '' === $file_id ) {
			$file_id = md5( 'wpci:' . (string) ( $item['file'] ?? '' ) );
		}

		return array( $file_id, (int) ( $item['chunk'] ?? 0 ) );
	}

	/**
	 * Make a Pinecone API request.
	 *
	 * @param string                    $method  HTTP method.
	 * @param string                    $url     Endpoint.
	 * @param string                    $api_key API key.
	 * @param array<string, mixed>|null $body    Optional JSON body.
	 * @param int                       $timeout Request timeout in seconds.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function request( string $method, string $url, string $api_key, ?array $body = null, int $timeout = 60 ): array|\WP_Error {
		$encoded = null;

		if ( null !== $body ) {
			$encoded = wp_json_encode( $body );

			if ( false === $encoded ) {
				return new \WP_Error(
					'aicbio_pinecone_encode_error',
					__( 'The Pinecone request could not be prepared.', 'chatquip' )
				);
			}
		}

		$args = array(
			'method'      => $method,
			'timeout'     => max( 1, $timeout ),
			'redirection' => 0,
			'headers'     => array(
				'Api-Key'               => $api_key,
				'Accept'                => 'application/json',
				'Content-Type'          => 'application/json',
				'X-Pinecone-Api-Version' => (string) apply_filters( 'aicbio_pinecone_api_version', self::API_VERSION ),
			),
			'user-agent'  => 'ChatQuip/' . AICBIO_VERSION,
		);

		if ( null !== $encoded ) {
			$args['body'] = $encoded;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'aicbio_pinecone_connection',
				__( 'Pinecone could not be reached. Check the site’s outbound connection and try again.', 'chatquip' )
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

			$detail = self::safe_error( $detail, $api_key );

			if ( 401 === $status || 403 === $status ) {
				return new \WP_Error(
					'aicbio_pinecone_unauthorized',
					__( 'Pinecone rejected the API key. Check the Pinecone API key and its project permissions.', 'chatquip' )
				);
			}

			if ( 404 === $status ) {
				return new \WP_Error(
					'aicbio_pinecone_not_found',
					__( 'The Pinecone index or endpoint was not found. Check the index name and try again.', 'chatquip' )
				);
			}

			if ( 429 === $status ) {
				return new \WP_Error(
					'aicbio_pinecone_rate_limited',
					__( 'Pinecone rate limit reached. Wait a moment and try again.', 'chatquip' )
				);
			}

			$message = sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Pinecone rejected the request (HTTP %d).', 'chatquip' ),
				$status
			);

			if ( '' !== $detail ) {
				$message .= ' ' . $detail;
			}

			return new \WP_Error( 'aicbio_pinecone_api_error', $message );
		}

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'aicbio_pinecone_invalid_response',
				__( 'Pinecone returned an invalid response.', 'chatquip' )
			);
		}

		return $decoded;
	}

	/**
	 * Namespace used by this site.
	 */
	private static function namespace_name(): string {
		$namespace = 'aicbio-' . substr( md5( home_url( '/' ) ), 0, 8 );

		/**
		 * Filter the Pinecone namespace used for this site's documents.
		 *
		 * @param string $namespace Namespace.
		 */
		return (string) apply_filters( 'aicbio_pinecone_namespace', $namespace );
	}

	/**
	 * Normalize a Pinecone index name.
	 *
	 * @param string $index_name Index name.
	 */
	private static function normalize_index_name( string $index_name ): string {
		$index_name = strtolower( sanitize_text_field( $index_name ) );
		$index_name = (string) preg_replace( '/[^a-z0-9-]/', '', $index_name );
		$index_name = trim( $index_name, '-' );

		return substr( $index_name, 0, 45 );
	}

	/**
	 * Normalize the index host returned by Pinecone.
	 *
	 * @param string $host Host.
	 */
	private static function normalize_host( string $host ): string {
		$host = trim( $host );
		$host = (string) preg_replace( '#^https?://#i', '', $host );

		return rtrim( $host, '/' );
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

		$message = (string) preg_replace( '/\bpc-[A-Za-z0-9\-]+/i', '[redacted]', $message );
		$message = (string) preg_replace( '/\s+/', ' ', $message );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( trim( $message ), 0, 300 );
		}

		return substr( trim( $message ), 0, 300 );
	}
}
