/**
 * AI provider admin actions: selection, key management and connection tests.
 */

import { useCallback, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const EMPTY_STATE = {
	active: 'mock',
	activeLabel: __( 'Demo', 'chatquip' ),
	providers: [],
};

function messageFromError( error, fallback ) {
	return typeof error?.message === 'string' && error.message
		? error.message
		: fallback;
}

function mergeProvider( state, provider ) {
	if ( ! provider?.id ) {
		return state;
	}

	const providers = ( state.providers || [] ).map( ( item ) =>
		item.id === provider.id ? provider : item
	);
	const activeLabel =
		state.active === provider.id ? provider.label : state.activeLabel;

	return {
		...state,
		activeLabel,
		providers,
	};
}

export default function useAiProvider( config, onProviderChange, notify ) {
	const restUrl = config?.restUrl || '/wp-json/chatquip/v1/';
	const [ ai, setAi ] = useState(
		config?.ai && Array.isArray( config.ai.providers )
			? config.ai
			: EMPTY_STATE
	);
	const [ busy, setBusy ] = useState( '' );

	const selectProvider = useCallback(
		async ( providerId ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `select:${ providerId }` );

			try {
				const state = await apiFetch( {
					url: `${ restUrl }ai-provider`,
					method: 'POST',
					data: { provider: providerId },
				} );

				if ( state && Array.isArray( state.providers ) ) {
					setAi( state );
					onProviderChange( state.active );
				}

				notify( {
					type: 'success',
					message: __(
						'The active AI provider was updated. Previously saved keys were kept.',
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
							'The AI provider could not be changed. Please try again.',
							'chatquip'
						)
					),
				} );

				return false;
			} finally {
				setBusy( '' );
			}
		},
		[ busy, notify, onProviderChange, restUrl ]
	);

	const saveKey = useCallback(
		async ( providerId, apiKey ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `save:${ providerId }` );

			try {
				const provider = await apiFetch( {
					url: `${ restUrl }ai-provider/key`,
					method: 'POST',
					data: {
						provider: providerId,
						api_key: apiKey,
					},
				} );

				setAi( ( previous ) => mergeProvider( previous, provider ) );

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
		async ( providerId ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `remove:${ providerId }` );

			try {
				const provider = await apiFetch( {
					url: `${ restUrl }ai-provider/key`,
					method: 'DELETE',
					data: { provider: providerId },
				} );

				setAi( ( previous ) => mergeProvider( previous, provider ) );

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

	const testConnection = useCallback(
		async ( providerId ) => {
			if ( busy ) {
				return false;
			}

			setBusy( `test:${ providerId }` );

			try {
				const result = await apiFetch( {
					url: `${ restUrl }ai-provider/test`,
					method: 'POST',
					data: { provider: providerId },
				} );

				if ( result?.provider ) {
					setAi( ( previous ) =>
						mergeProvider( previous, result.provider )
					);
				}

				notify( {
					type: result?.success ? 'success' : 'error',
					message:
						result?.message ||
						( result?.success
							? __( 'Connection successful.', 'chatquip' )
							: __( 'Connection failed.', 'chatquip' ) ),
				} );

				return !! result?.success;
			} catch ( error ) {
				notify( {
					type: 'error',
					message: messageFromError(
						error,
						__(
							'The connection test could not be completed. Please try again.',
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

	return {
		ai,
		busy,
		selectProvider,
		saveKey,
		removeKey,
		testConnection,
	};
}
