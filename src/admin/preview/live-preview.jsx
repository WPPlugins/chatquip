/**
 * Live chatbot preview for the settings screen.
 */

import { __ } from '@wordpress/i18n';
import {
	BotPlaceholderIcon,
	ChatIcon,
	SendIcon,
	UserPlaceholderIcon,
} from '../components/icons';

function PreviewAvatar( { value, variant, size = 26 } ) {
	const style = { width: size, height: size };

	if ( value?.url ) {
		return (
			<img
				className="aicbio-preview__avatar"
				src={ value.url }
				alt=""
				style={ style }
			/>
		);
	}

	return (
		<span
			className={ `aicbio-preview__avatar is-${ variant }` }
			style={ style }
			aria-hidden="true"
		>
			{ variant === 'user' ? (
				<UserPlaceholderIcon width="15" height="15" />
			) : (
				<BotPlaceholderIcon width="15" height="15" />
			) }
		</span>
	);
}

export default function LivePreview( { settings } ) {
	const colors = settings.colors || {};
	const position = settings.position === 'left' ? 'left' : 'right';

	const vars = {
		'--preview-primary': colors.primary,
		'--preview-bg': colors.background,
		'--preview-text': colors.text,
		'--preview-user-bubble': colors.user_bubble,
		'--preview-user-text': colors.user_text,
		'--preview-bot-bubble': colors.bot_bubble,
		'--preview-bot-text': colors.bot_text,
		'--preview-button': colors.button,
		'--preview-button-icon': colors.button_icon,
		'--preview-header-bg': colors.header_bg,
		'--preview-header-text': colors.header_text,
		'--preview-radius': `${ Number( settings.radius ) || 0 }px`,
	};

	return (
		<div className="aicbio-preview">
			<div className="aicbio-preview__heading">
				<span className="aicbio-preview__title">
					{ __( 'Live preview', 'chatquip' ) }
				</span>
				<span className="aicbio-preview__badge">
					{ position === 'left'
						? __( 'Bottom left', 'chatquip' )
						: __( 'Bottom right', 'chatquip' ) }
				</span>
			</div>

			<div
				className={ `aicbio-preview__stage aicbio-preview__stage--${ position }` }
				style={ vars }
			>
				<div className="aicbio-preview__window">
					<div className="aicbio-preview__header">
						<PreviewAvatar
							value={ settings.avatars?.bot }
							variant="bot"
							size={ 30 }
						/>
						<div className="aicbio-preview__identity">
							<strong>
								{ settings.name ||
									__( 'Chat Assistant', 'chatquip' ) }
							</strong>
							<span>
								<i
									className="aicbio-preview__dot"
									aria-hidden="true"
								/>
								{ __( 'Online', 'chatquip' ) }
							</span>
						</div>
					</div>

					<div className="aicbio-preview__messages">
						{ settings.welcome_message && (
							<div className="aicbio-preview__row is-bot">
								<PreviewAvatar
									value={ settings.avatars?.bot }
									variant="bot"
									size={ 22 }
								/>
								<div className="aicbio-preview__bubble is-bot">
									{ settings.welcome_message }
								</div>
							</div>
						) }
						<div className="aicbio-preview__row is-user">
							<div className="aicbio-preview__bubble is-user">
								{ __(
									'Hi! I have a quick question…',
									'chatquip'
								) }
							</div>
							<PreviewAvatar
								value={ settings.avatars?.user }
								variant="user"
								size={ 22 }
							/>
						</div>
					</div>

					<div className="aicbio-preview__composer">
						<span className="aicbio-preview__placeholder">
							{ settings.placeholder ||
								__( 'Type your message…', 'chatquip' ) }
						</span>
						<span
							className="aicbio-preview__send"
							aria-hidden="true"
						>
							<SendIcon width="14" height="14" />
						</span>
					</div>
				</div>

				<div
					className={ `aicbio-preview__launcher aicbio-preview__launcher--${ position }` }
					aria-hidden="true"
				>
					<ChatIcon width="20" height="20" />
				</div>
			</div>

			<p className="aicbio-preview__hint">
				{ __(
					'Changes appear live here. Save to update the front end.',
					'chatquip'
				) }
			</p>
		</div>
	);
}
