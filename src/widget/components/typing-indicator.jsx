/**
 * Typing indicator bubble.
 */

import { __ } from '@wordpress/i18n';
import Avatar from './avatar';

export default function TypingIndicator( { avatarUrl, name } ) {
	return (
		<div
			className="aicbio-row aicbio-row--bot aicbio-row--typing"
			aria-label={ __( 'Assistant is typing', 'chatquip' ) }
		>
			<Avatar url={ avatarUrl } name={ name } type="bot" size={ 28 } />
			<div
				className="aicbio-bubble aicbio-bubble--bot aicbio-typing"
				aria-hidden="true"
			>
				<span className="aicbio-typing__dot" />
				<span className="aicbio-typing__dot" />
				<span className="aicbio-typing__dot" />
			</div>
		</div>
	);
}
