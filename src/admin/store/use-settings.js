/**
 * Admin settings store: local edits, dirty tracking and persistence.
 */

import { useCallback, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/**
 * Immutably set a nested value by dot path.
 *
 * @param {Object}  object Source object.
 * @param {string}  path   Dot-separated path.
 * @param {unknown} value  New value.
 * @return {Object} Updated copy.
 */
function setIn( object, path, value ) {
	const keys = path.split( '.' );
	const next = { ...object };
	let cursor = next;

	keys.forEach( ( key, index ) => {
		if ( index === keys.length - 1 ) {
			cursor[ key ] = value;
			return;
		}

		const current = cursor[ key ];
		cursor[ key ] = Array.isArray( current )
			? [ ...current ]
			: { ...current };
		cursor = cursor[ key ];
	} );

	return next;
}

export default function useSettings( config ) {
	const [ settings, setSettings ] = useState( config.settings );
	const [ saved, setSaved ] = useState( config.settings );
	const [ status, setStatus ] = useState( 'idle' );
	const [ toast, setToast ] = useState( null );

	const dirty = useMemo(
		() => JSON.stringify( settings ) !== JSON.stringify( saved ),
		[ settings, saved ]
	);

	const update = useCallback( ( path, value ) => {
		setSettings( ( previous ) => setIn( previous, path, value ) );
	}, [] );

	/**
	 * Reflect a provider that was persisted by a dedicated AI endpoint. Both
	 * copies are updated so switching providers does not create a dirty state.
	 *
	 * @param {string} provider Provider ID.
	 */
	const applyProvider = useCallback( ( provider ) => {
		setSettings( ( previous ) => ( {
			...previous,
			provider,
		} ) );
		setSaved( ( previous ) => ( {
			...previous,
			provider,
		} ) );
	}, [] );

	const notify = useCallback( ( nextToast ) => setToast( nextToast ), [] );

	const updateColor = useCallback(
		( key, value ) => {
			update( `colors.${ key }`, value );
		},
		[ update ]
	);

	const save = useCallback( async () => {
		setStatus( 'saving' );

		const payload = {
			...settings,
			avatars: {
				bot: Number( settings.avatars?.bot?.id ) || 0,
				user: Number( settings.avatars?.user?.id ) || 0,
			},
		};

		try {
			const fresh = await apiFetch( {
				url: `${ config.restUrl }settings`,
				method: 'POST',
				data: payload,
			} );

			setSettings( fresh );
			setSaved( fresh );
			setStatus( 'saved' );
			setToast( {
				type: 'success',
				message: __( 'Settings saved.', 'chatquip' ),
			} );

			window.setTimeout( () => {
				setStatus( ( current ) =>
					current === 'saved' ? 'idle' : current
				);
			}, 2000 );
		} catch ( error ) {
			setStatus( 'error' );
			setToast( {
				type: 'error',
				message:
					typeof error?.message === 'string' && error.message
						? error.message
						: __(
								'The settings could not be saved. Please try again.',
								'chatquip'
							),
			} );
		}
	}, [ config.restUrl, settings ] );

	const dismissToast = useCallback( () => setToast( null ), [] );

	return {
		settings,
		dirty,
		status,
		toast,
		update,
		updateColor,
		applyProvider,
		notify,
		save,
		dismissToast,
	};
}
