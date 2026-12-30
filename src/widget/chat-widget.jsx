/**
 * Root chatbot widget: state, theming and settings refresh.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import ChatWindow from './components/chat-window';
import Launcher from './components/launcher';
import useChat from './hooks/use-chat';

const FALLBACK_COLORS = {
	primary: '#4f46e5',
	secondary: '#eef2ff',
	background: '#ffffff',
	text: '#1f2937',
	user_bubble: '#4f46e5',
	user_text: '#ffffff',
	bot_bubble: '#f3f4f6',
	bot_text: '#1f2937',
	button: '#4f46e5',
	button_icon: '#ffffff',
	header_bg: '#4f46e5',
	header_text: '#ffffff',
};

function defaults() {
	return {
		enabled: true,
		name: __( 'Chat Assistant', 'chatquip' ),
		welcome_message: '',
		placeholder: __( 'Type your message…', 'chatquip' ),
		max_message_length: 2000,
		position: 'right',
		radius: 14,
		width: 380,
		height: 560,
		colors: FALLBACK_COLORS,
		avatars: {
			bot: { id: 0, url: '' },
			user: { id: 0, url: '' },
		},
		typing_indicator: true,
		auto_open_delay: 0,
		hide_on_mobile: false,
	};
}

function mergeSettings( base, incoming ) {
	const next = incoming && typeof incoming === 'object' ? incoming : {};

	return {
		...base,
		...next,
		colors: { ...base.colors, ...( next.colors || {} ) },
		avatars: {
			bot: { ...base.avatars.bot, ...( next.avatars?.bot || {} ) },
			user: { ...base.avatars.user, ...( next.avatars?.user || {} ) },
		},
	};
}

function themeVars( settings ) {
	const colors = settings.colors || {};
	const vars = {
		'--aicbio-primary': colors.primary,
		'--aicbio-secondary': colors.secondary,
		'--aicbio-bg': colors.background,
		'--aicbio-text': colors.text,
		'--aicbio-user-bubble': colors.user_bubble,
		'--aicbio-user-text': colors.user_text,
		'--aicbio-bot-bubble': colors.bot_bubble,
		'--aicbio-bot-text': colors.bot_text,
		'--aicbio-button': colors.button,
		'--aicbio-button-icon': colors.button_icon,
		'--aicbio-header-bg': colors.header_bg,
		'--aicbio-header-text': colors.header_text,
		'--aicbio-radius': `${ Number( settings.radius ) || 0 }px`,
		'--aicbio-width': `${ Number( settings.width ) || 380 }px`,
		'--aicbio-height': `${ Number( settings.height ) || 560 }px`,
	};

	Object.keys( vars ).forEach( ( key ) => {
		if ( ! vars[ key ] ) {
			delete vars[ key ];
		}
	} );

	return vars;
}

export default function ChatWidget( { config } ) {
	const [ settings, setSettings ] = useState( () =>
		mergeSettings( defaults(), config?.settings )
	);
	const [ isOpen, setIsOpen ] = useState( false );
	const launcherRef = useRef( null );
	const autoOpenedRef = useRef( false );
	const userInteractedRef = useRef( false );
	const initialSettingsRef = useRef( settings );

	const { messages, isTyping, send } = useChat( {
		...config,
		settings: initialSettingsRef.current,
	} );

	const restUrl = config?.restUrl;

	// Refresh settings from the REST API so appearance edits are reflected
	// without waiting for a full page cache flush.
	useEffect( () => {
		if ( ! restUrl ) {
			return undefined;
		}

		let alive = true;

		apiFetch( { url: `${ restUrl }settings` } )
			.then( ( data ) => {
				if ( alive && data && typeof data === 'object' ) {
					setSettings( ( previous ) =>
						mergeSettings( previous, data )
					);
				}
			} )
			.catch( () => {
				// The localized settings remain in effect.
			} );

		return () => {
			alive = false;
		};
	}, [ restUrl ] );

	const close = useCallback( () => {
		userInteractedRef.current = true;
		setIsOpen( false );
		window.setTimeout( () => launcherRef.current?.focus(), 0 );
	}, [] );

	const toggle = useCallback( () => {
		userInteractedRef.current = true;
		setIsOpen( ( previous ) => ! previous );
	}, [] );

	useEffect( () => {
		if ( ! isOpen ) {
			return undefined;
		}

		const onKeyDown = ( event ) => {
			if ( event.key === 'Escape' ) {
				close();
			}
		};

		document.addEventListener( 'keydown', onKeyDown );

		return () => document.removeEventListener( 'keydown', onKeyDown );
	}, [ isOpen, close ] );

	const autoOpenDelay = Number( settings.auto_open_delay ) || 0;

	useEffect( () => {
		if ( autoOpenedRef.current || autoOpenDelay <= 0 ) {
			return undefined;
		}

		autoOpenedRef.current = true;
		const timer = window.setTimeout( () => {
			if ( ! userInteractedRef.current ) {
				setIsOpen( true );
			}
		}, autoOpenDelay * 1000 );

		return () => window.clearTimeout( timer );
	}, [ autoOpenDelay ] );

	if ( settings.enabled === false ) {
		return null;
	}

	const position = settings.position === 'left' ? 'left' : 'right';
	const classes = [
		'aicbio-widget',
		`aicbio--${ position }`,
		settings.hide_on_mobile ? 'aicbio--hide-mobile' : '',
	]
		.filter( Boolean )
		.join( ' ' );

	return (
		<div className={ classes } style={ themeVars( settings ) }>
			<ChatWindow
				isOpen={ isOpen }
				settings={ settings }
				messages={ messages }
				isTyping={ isTyping }
				onClose={ close }
				onSend={ send }
			/>
			<Launcher
				ref={ launcherRef }
				isOpen={ isOpen }
				onClick={ toggle }
			/>
		</div>
	);
}
