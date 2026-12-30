/**
 * Scrollable message list.
 */

import { useEffect, useRef } from '@wordpress/element';
import MessageBubble from './message-bubble';
import TypingIndicator from './typing-indicator';

export default function MessageList( { messages, isTyping, settings } ) {
	const scrollRef = useRef( null );
	const avatars = settings.avatars || {};

	useEffect( () => {
		const element = scrollRef.current;

		if ( element ) {
			element.scrollTop = element.scrollHeight;
		}
	}, [ messages, isTyping ] );

	return (
		<div
			className="aicbio-messages"
			ref={ scrollRef }
			aria-live="polite"
			aria-relevant="additions text"
		>
			{ messages.map( ( message ) => (
				<MessageBubble
					key={ message.id }
					message={ message }
					botAvatar={ avatars.bot?.url }
					userAvatar={ avatars.user?.url }
					botName={ settings.name }
				/>
			) ) }

			{ isTyping && settings.typing_indicator && (
				<TypingIndicator
					avatarUrl={ avatars.bot?.url }
					name={ settings.name }
				/>
			) }
		</div>
	);
}
