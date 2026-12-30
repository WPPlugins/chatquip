/**
 * Admin application entry point.
 */

import apiFetch from '@wordpress/api-fetch';
import { createRoot, render } from '@wordpress/element';
import App from './app';
import './style.scss';

const config = window.aicbioAdmin || {};

if ( config.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
}

const container = document.getElementById( 'aicbio-admin' );

if ( container ) {
	const app = <App config={ config } />;

	if ( typeof createRoot === 'function' ) {
		createRoot( container ).render( app );
	} else if ( typeof render === 'function' ) {
		// Back-compat for WordPress < 6.6.
		render( app, container );
	}
}
