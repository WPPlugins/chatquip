/**
 * Chat window: header, conversation and composer.
 */

import { __ } from '@wordpress/i18n';
import Avatar from './avatar';
import { CloseIcon } from './icons';
import MessageList from './message-list';
import MessageInput from './message-input';

export default function ChatWindow( {
	isOpen,
	settings,
	messages,
	isTyping,
	onClose,
	onSend,
} ) {
	const avatars = settings.avatars || {};

	return (
		<section
			id="aicbio-window"
			className={ `aicbio-window${ isOpen ? ' is-open' : '' }` }
			role="dialog"
			aria-label={ settings.name }
			aria-hidden={ ! isOpen }
		>
			<header className="aicbio-header">
				<div className="aicbio-header__identity">
					<Avatar
						url={ avatars.bot?.url }
						name={ settings.name }
						type="bot"
						size={ 40 }
					/>
					<div className="aicbio-header__meta">
						<div className="aicbio-header__name">
							{ settings.name }
						</div>
						<div className="aicbio-header__status">
							<span
								className="aicbio-status-dot"
								aria-hidden="true"
							/>
							{ __( 'Online', 'chatquip' ) }
						</div>
					</div>
				</div>
				<button
					type="button"
					className="aicbio-header__close"
					onClick={ onClose }
					aria-label={ __( 'Close chat', 'chatquip' ) }
				>
					<CloseIcon width="20" height="20" />
				</button>
			</header>

			<MessageList
				messages={ messages }
				isTyping={ isTyping }
				settings={ settings }
			/>

			<MessageInput
				onSend={ onSend }
				placeholder={ settings.placeholder }
				maxLength={ settings.max_message_length }
				busy={ isTyping }
				active={ isOpen }
			/>
		</section>
	);
}
