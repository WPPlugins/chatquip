/**
 * Warn before leaving the admin page with unsaved changes.
 */

import { useEffect } from '@wordpress/element';

/**
 * Ask the browser to confirm before the page is unloaded while changes are
 * pending. Browsers control the wording of the prompt and may ignore it until
 * the visitor has interacted with the page.
 *
 * @param {boolean} hasUnsavedChanges Whether a draft change is pending.
 */
export default function useUnsavedChangesWarning( hasUnsavedChanges ) {
	useEffect( () => {
		if ( ! hasUnsavedChanges ) {
			return undefined;
		}

		const handleBeforeUnload = ( event ) => {
			event.preventDefault();
			// Legacy browsers require a truthy returnValue to show a prompt.
			event.returnValue = true;
		};

		window.addEventListener( 'beforeunload', handleBeforeUnload );

		return () => {
			window.removeEventListener( 'beforeunload', handleBeforeUnload );
		};
	}, [ hasUnsavedChanges ] );
}
