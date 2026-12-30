<?php
/**
 * Knowledge base REST endpoints.
 *
 * @package AICBIO
 */

namespace AICBIO;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin-only knowledge routes.
 */
final class Knowledge_Rest {

	/**
	 * REST namespace.
	 */
	private const NAMESPACE = 'chatquip/v1';

	/**
	 * Hook registration.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/knowledge',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_state' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/knowledge/keys',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_key' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'key_type' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'api_key'  => array(
							'required' => true,
							'type'     => 'string',
						),
						'provider' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_key' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'key_type' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'provider' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/knowledge/files',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload_file' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/knowledge/files/(?P<id>[a-f0-9-]+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_file' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/knowledge/embeddings',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generate_embeddings' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'provider' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'model'    => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/knowledge/pinecone',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'store_pinecone' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'provider' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'model'    => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'index'    => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/knowledge/logs/(?P<file>[A-Za-z0-9._-]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'read_log' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'file' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_file_name',
					),
				),
			)
		);
	}

	/**
	 * Return the current knowledge state.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_state(): \WP_REST_Response {
		return rest_ensure_response( Knowledge::get_state() );
	}

	/**
	 * Save a Pinecone or embedding API key.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_key( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Knowledge::save_key(
			(string) $request->get_param( 'key_type' ),
			$request->get_param( 'api_key' ),
			(string) $request->get_param( 'provider' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Remove a Pinecone or embedding API key.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_key( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Knowledge::remove_key(
			(string) $request->get_param( 'key_type' ),
			(string) $request->get_param( 'provider' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Upload a knowledge document.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_file( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$files = $request->get_file_params();

		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new \WP_Error(
				'aicbio_upload_missing',
				__( 'Choose a document to upload.', 'chatquip' ),
				array( 'status' => 400 )
			);
		}

		$result = Knowledge::upload_file( $files['file'] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Delete a knowledge document.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_file( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Knowledge::delete_file( (string) $request->get_param( 'id' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Generate embeddings for the uploaded documents.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function generate_embeddings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Knowledge_Embeddings::generate(
			(string) $request->get_param( 'provider' ),
			(string) $request->get_param( 'model' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Store uploaded documents in Pinecone.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function store_pinecone( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Pinecone_Store::store(
			(string) $request->get_param( 'provider' ),
			(string) $request->get_param( 'model' ),
			(string) $request->get_param( 'index' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Read an embedding log.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function read_log( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Knowledge_Embeddings::read_log( (string) $request->get_param( 'file' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Permission check: capability plus nonce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_manage( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'aicbio_forbidden',
				__( 'You are not allowed to manage the knowledge base.', 'chatquip' ),
				array( 'status' => 403 )
			);
		}

		$nonce = (string) $request->get_header( 'X-WP-Nonce' );

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'aicbio_bad_nonce',
				__( 'Security check failed. Please reload the page and try again.', 'chatquip' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}
}
