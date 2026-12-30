/**
 * Chat conversation hook: optimistic messages, REST calls, typing state.
 */

import { useCallback, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

let messageCounter = 0;

function createMessage( role, content, extra = {} ) {
	messageCounter += 1;

	return {
		id: `aicbio-${ Date.now() }-${ messageCounter }`,
		role,
		content,
		...extra,
	};
}

function wait( ms ) {
	return new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );
}

export default function useChat( config ) {
	const settings = config?.settings || {};
	const restUrl = config?.restUrl || '/wp-json/chatquip/v1/';

	const [ messages, setMessages ] = useState( () =>
		settings.welcome_message
			? [ createMessage( 'bot', settings.welcome_message ) ]
			: []
	);
	const [ isTyping, setIsTyping ] = useState( false );
	const messagesRef = useRef( messages );
	messagesRef.current = messages;

	const send = useCallback(
		async ( rawText ) => {
			const text = rawText.trim();

			if ( ! text || isTyping ) {
				return false;
			}

			const userMessage = createMessage( 'user', text );
			const history = messagesRef.current
				.slice( -12 )
				.map( ( message ) => ( {
					role: message.role === 'bot' ? 'assistant' : 'user',
					content: message.content,
				} ) );

			setMessages( ( previous ) => [ ...previous, userMessage ] );
			setIsTyping( true );

			try {
				const [ data ] = await Promise.all( [
					apiFetch( {
						url: `${ restUrl }chat`,
						method: 'POST',
						data: {
							message: text,
							history,
							page_url: `${ window.location.origin }${ window.location.pathname }`,
							page_title: document.title,
						},
					} ),
					wait( 650 ),
				] );

				const reply =
					typeof data?.reply === 'string' && data.reply.trim()
						? data.reply
						: __(
								'Sorry, I did not get a response. Please try again.',
								'chatquip'
							);

				setMessages( ( previous ) => [
					...previous,
					createMessage( 'bot', reply ),
				] );

				return true;
			} catch ( error ) {
				const fallback = __(
					'Sorry, something went wrong. Please try again in a moment.',
					'chatquip'
				);
				const message =
					typeof error?.message === 'string' && error.message
						? error.message
						: fallback;

				setMessages( ( previous ) => [
					...previous,
					createMessage( 'bot', message, { error: true } ),
				] );

				return false;
			} finally {
				setIsTyping( false );
			}
		},
		[ isTyping, restUrl ]
	);

	return { messages, isTyping, send };
}
