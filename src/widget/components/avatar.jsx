/**
 * Avatar with graceful fallback.
 */

import { SparklesIcon, UserIcon } from './icons';

export default function Avatar( {
	url,
	name,
	type = 'bot',
	size = 32,
	className = '',
} ) {
	const style = { width: size, height: size };

	if ( url ) {
		return (
			<img
				className={ `aicbio-avatar ${ className }` }
				src={ url }
				alt=""
				width={ size }
				height={ size }
				style={ style }
				loading="lazy"
				decoding="async"
			/>
		);
	}

	return (
		<span
			className={ `aicbio-avatar aicbio-avatar--fallback aicbio-avatar--${ type } ${ className }` }
			style={ style }
			aria-hidden="true"
			title={ name || undefined }
		>
			{ type === 'user' ? (
				<UserIcon width="16" height="16" />
			) : (
				<SparklesIcon width="16" height="16" />
			) }
		</span>
	);
}
