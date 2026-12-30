/**
 * Toast notification.
 */

import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AlertIcon, CheckIcon } from './icons';

export default function Toast( { toast, onDismiss } ) {
	useEffect( () => {
		const timer = window.setTimeout( onDismiss, 4000 );

		return () => window.clearTimeout( timer );
	}, [ toast, onDismiss ] );

	return (
		<div
			className={ `aicbio-toast aicbio-toast--${ toast.type === 'error' ? 'error' : 'success' }` }
			role="status"
			aria-live="polite"
		>
			<span className="aicbio-toast__icon">
				{ toast.type === 'error' ? <AlertIcon /> : <CheckIcon /> }
			</span>
			<span className="aicbio-toast__message">{ toast.message }</span>
			<button
				type="button"
				className="aicbio-toast__close"
				onClick={ onDismiss }
				aria-label={ __( 'Dismiss notification', 'chatquip' ) }
			>
				&times;
			</button>
		</div>
	);
}
