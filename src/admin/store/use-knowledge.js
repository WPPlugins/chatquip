/**
 * Knowledge base admin actions: credentials and document uploads.
 */

import { useCallback, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

const EMPTY_STATE = {
	files: [],
	keys: {
		pinecone: false,
		embedding: {},
	},
	providers: [],
	activeProvider: 'openai',
	maxUploadSize: 0,
	maxUploadSizeLabel: '',
	allowedExtensions: [],
};

function messageFromError( error, fallback ) {
	return typeof error?.message === 'string' && error.message
		? error.message
		: fallback;
}

export default function useKnowledge( config, notify ) {
	const restUrl = config?.restUrl || '/wp-json/chatquip/v1/';
	const [ knowledge, setKnowledge ] = useState( () =>
		config?.knowledge && Array.isArray( config.knowledge.files )
			? config.knowledge
			: EMPTY_STATE
	);
	const [ busy, setBusy ] = useState( '' );

	const saveKey = useCallback(
		async ( keyType, apiKey, provider = '' ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `key:${ keyType }` );

			try {
				const next = await apiFetch( {
					url: `${ restUrl }knowledge/keys`,
					method: 'POST',
					data: {
						key_type: keyType,
						api_key: apiKey,
						provider,
					},
				} );

				if ( next && Array.isArray( next.files ) ) {
					setKnowledge( next );
				}

				notify( {
					type: 'success',
					message: __( 'API key saved securely.', 'chatquip' ),
				} );

				return true;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The API key could not be saved. Please try again.',
							'chatquip'
						)
					),
				} );

				return false;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	const removeKey = useCallback(
		async ( keyType, provider = '' ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `remove:${ keyType }` );

			try {
				const next = await apiFetch( {
					url: `${ restUrl }knowledge/keys`,
					method: 'DELETE',
					data: {
						key_type: keyType,
						provider,
					},
				} );

				if ( next && Array.isArray( next.files ) ) {
					setKnowledge( next );
				}

				notify( {
					type: 'success',
					message: __(
						'The stored API key was removed.',
						'chatquip'
					),
				} );

				return true;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The API key could not be removed. Please try again.',
							'chatquip'
						)
					),
				} );

				return false;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	const uploadFiles = useCallback(
		async ( fileList ) => {
			const files = Array.from( fileList || [] );

			if ( ! files.length || busy ) {
				return false;
			}

			setBusy( 'upload' );

			try {
				for ( const file of files ) {
					const form = new FormData();
					form.append( 'file', file );

					const next = await apiFetch( {
						url: `${ restUrl }knowledge/files`,
						method: 'POST',
						body: form,
					} );

					if ( next && Array.isArray( next.files ) ) {
						setKnowledge( next );
					}
				}

				notify( {
					type: 'success',
					message:
						files.length === 1
							? __( 'Document uploaded.', 'chatquip' )
							: __( 'Documents uploaded.', 'chatquip' ),
				} );

				return true;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The document could not be uploaded. Please try again.',
							'chatquip'
						)
					),
				} );

				return false;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	const deleteFile = useCallback(
		async ( id ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `delete:${ id }` );

			try {
				const next = await apiFetch( {
					url: `${ restUrl }knowledge/files/${ id }`,
					method: 'DELETE',
				} );

				if ( next && Array.isArray( next.files ) ) {
					setKnowledge( next );
				}

				notify( {
					type: 'success',
					message: __( 'Document removed.', 'chatquip' ),
				} );

				return true;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The document could not be removed. Please try again.',
							'chatquip'
						)
					),
				} );

				return false;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	const generateEmbeddings = useCallback(
		async ( provider, model ) => {
			if ( busy ) {
				return null;
			}

			setBusy( 'embeddings' );

			try {
				const result = await apiFetch( {
					url: `${ restUrl }knowledge/embeddings`,
					method: 'POST',
					data: {
						provider,
						model,
					},
				} );

				const count = Number( result?.embeddings ) || 0;
				const errors = Array.isArray( result?.errors )
					? result.errors.length
					: 0;

				notify( {
					type: errors > 0 ? 'error' : 'success',
					message:
						errors > 0
							? sprintf(
									/* translators: 1: embeddings generated, 2: files with errors. */
									__(
										'Generated %1$d embeddings with %2$d file error(s). Check the log for details.',
										'chatquip'
									),
									count,
									errors
								)
							: sprintf(
									/* translators: %d: embeddings generated. */
									__(
										'Generated %d embeddings.',
										'chatquip'
									),
									count
								),
				} );

				return result;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'Embeddings could not be generated. Please try again.',
							'chatquip'
						)
					),
				} );

				return null;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	const readLog = useCallback(
		async ( file ) => {
			if ( busy || ! file ) {
				return null;
			}

			setBusy( 'log' );

			try {
				return await apiFetch( {
					url: `${ restUrl }knowledge/logs/${ encodeURIComponent( file ) }`,
					method: 'GET',
				} );
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The embedding log could not be read.',
							'chatquip'
						)
					),
				} );

				return null;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	const storeToPinecone = useCallback(
		async ( provider, model, index ) => {
			if ( busy ) {
				return null;
			}

			setBusy( 'pinecone' );

			try {
				const result = await apiFetch( {
					url: `${ restUrl }knowledge/pinecone`,
					method: 'POST',
					data: {
						provider,
						model,
						index,
					},
				} );

				const stored = Number( result?.stored ) || 0;
				const errors = Array.isArray( result?.errors )
					? result.errors.length
					: 0;

				notify( {
					type: errors > 0 ? 'error' : 'success',
					message:
						errors > 0
							? sprintf(
									/* translators: 1: documents stored, 2: files with errors. */
									__(
										'Stored %1$d documents with %2$d file error(s). Check the log for details.',
										'chatquip'
									),
									stored,
									errors
								)
							: sprintf(
									/* translators: %d: documents stored. */
									__(
										'Stored %d documents in Pinecone.',
										'chatquip'
									),
									stored
								),
				} );

				return result;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The documents could not be stored in Pinecone. Please try again.',
							'chatquip'
						)
					),
				} );

				return null;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, restUrl ]
	);

	return {
		knowledge,
		busy,
		saveKey,
		removeKey,
		uploadFiles,
		deleteFile,
		generateEmbeddings,
		readLog,
		storeToPinecone,
	};
}
