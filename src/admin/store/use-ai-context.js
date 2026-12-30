/**
 * AI context editor state and persistence.
 */

import { useCallback, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const EMPTY_CONTEXT = {
	context: '',
	defaultContext: '',
	maxLength: 10000,
	isDefault: true,
};

function messageFromError( error, fallback ) {
	return typeof error?.message === 'string' && error.message
		? error.message
		: fallback;
}

export default function useAiContext( config, notify ) {
	const restUrl = config?.restUrl || '/wp-json/chatquip/v1/';
	const [ state, setState ] = useState(
		config?.aiContext && typeof config.aiContext.context === 'string'
			? config.aiContext
			: EMPTY_CONTEXT
	);
	const [ draft, setDraft ] = useState( state.context );
	const [ busy, setBusy ] = useState( '' );
	const [ feedback, setFeedback ] = useState( null );

	const updateDraft = useCallback( ( value ) => {
		setDraft( value );
		setFeedback( null );
	}, [] );

	const applyState = useCallback( ( next ) => {
		if ( next && typeof next.context === 'string' ) {
			setState( next );
			setDraft( next.context );
		}
	}, [] );

	const save = useCallback( async () => {
		if ( busy ) {
			return false;
		}

		setBusy( 'save' );
		setFeedback( null );

		try {
			const next = await apiFetch( {
				url: `${ restUrl }ai-context`,
				method: 'POST',
				data: { context: draft },
			} );

			applyState( next );
			setFeedback( {
				type: 'success',
				message: __( 'AI context saved.', 'chatquip' ),
			} );
			notify( {
				type: 'success',
				message: __(
					'The AI context was saved and will be used for every new conversation.',
					'chatquip'
				),
			} );

			return true;
		} catch ( error ) {
			const message = messageFromError(
				error,
				__(
					'The AI context could not be saved. Please try again.',
					'chatquip'
				)
			);

			setFeedback( { type: 'error', message } );
			notify( { type: 'error', message } );

			return false;
		} finally {
			setBusy( '' );
		}
	}, [ applyState, busy, draft, notify, restUrl ] );

	const restoreDefault = useCallback( async () => {
		if ( busy ) {
			return false;
		}

		setBusy( 'reset' );
		setFeedback( null );

		try {
			const next = await apiFetch( {
				url: `${ restUrl }ai-context/reset`,
				method: 'POST',
			} );

			applyState( next );
			setFeedback( {
				type: 'success',
				message: __(
					'The default AI context was restored.',
					'chatquip'
				),
			} );
			notify( {
				type: 'success',
				message: __(
					'The default AI context was restored and saved.',
					'chatquip'
				),
			} );

			return true;
		} catch ( error ) {
			const message = messageFromError(
				error,
				__(
					'The default AI context could not be restored. Please try again.',
					'chatquip'
				)
			);

			setFeedback( { type: 'error', message } );
			notify( { type: 'error', message } );

			return false;
		} finally {
			setBusy( '' );
		}
	}, [ applyState, busy, notify, restUrl ] );

	return {
		context: state.context,
		defaultContext: state.defaultContext,
		maxLength: state.maxLength || 10000,
		isDefault: !! state.isDefault,
		draft,
		busy,
		feedback,
		dirty: draft !== state.context,
		updateDraft,
		save,
		restoreDefault,
	};
}
