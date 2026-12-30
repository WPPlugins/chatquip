/**
 * Floating launcher button.
 */

import { forwardRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ChatIcon, CloseIcon } from './icons';

const Launcher = forwardRef( function LauncherButton(
	{ isOpen, onClick },
	ref
) {
	return (
		<button
			type="button"
			ref={ ref }
			className={ `aicbio-launcher${ isOpen ? ' is-open' : '' }` }
			onClick={ onClick }
			aria-label={
				isOpen
					? __( 'Close chat', 'chatquip' )
					: __( 'Open chat', 'chatquip' )
			}
			aria-expanded={ isOpen }
			aria-controls="aicbio-window"
		>
			<span
				className="aicbio-launcher__icon"
				key={ isOpen ? 'close' : 'open' }
			>
				{ isOpen ? <CloseIcon /> : <ChatIcon /> }
			</span>
		</button>
	);
} );

export default Launcher;
