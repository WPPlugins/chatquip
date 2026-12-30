/**
 * Frontend widget entry point.
 */

import apiFetch from '@wordpress/api-fetch';
import { createRoot, render } from '@wordpress/element';
import ChatWidget from './chat-widget';
import './style.scss';

const config = window.aicbioWidget || {};

if ( config.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
}

function mount() {
	const container = document.getElementById( 'aicbio-root' );

	if ( ! container ) {
		return;
	}

	const app = <ChatWidget config={ config } />;

	if ( typeof createRoot === 'function' ) {
		createRoot( container ).render( app );
	} else if ( typeof render === 'function' ) {
		// Back-compat for WordPress < 6.6.
		render( app, container );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
