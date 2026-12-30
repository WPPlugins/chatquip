/**
 * Single chat message row.
 */

import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import Avatar from './avatar';

const REMARK_PLUGINS = [ remarkGfm ];

function MarkdownLink( { href, children } ) {
	return (
		<a href={ href } target="_blank" rel="noopener noreferrer nofollow">
			{ children }
		</a>
	);
}

const MARKDOWN_COMPONENTS = {
	a: MarkdownLink,
	// Do not auto-load remote images from model output. Links remain clickable.
	img: () => null,
};

export default function MessageBubble( {
	message,
	botAvatar,
	userAvatar,
	botName,
} ) {
	const isUser = message.role === 'user';

	return (
		<div
			className={ `aicbio-row aicbio-row--${ isUser ? 'user' : 'bot' }${
				message.error ? ' aicbio-row--error' : ''
			}` }
		>
			<Avatar
				url={ isUser ? userAvatar : botAvatar }
				name={ isUser ? undefined : botName }
				type={ isUser ? 'user' : 'bot' }
				size={ 28 }
			/>
			<div
				className={ `aicbio-bubble aicbio-bubble--${ isUser ? 'user' : 'bot' }` }
				dir="auto"
			>
				{ isUser ? (
					message.content
				) : (
					<div className="aicbio-markdown">
						<ReactMarkdown
							remarkPlugins={ REMARK_PLUGINS }
							components={ MARKDOWN_COMPONENTS }
							skipHtml
						>
							{ message.content }
						</ReactMarkdown>
					</div>
				) }
			</div>
		</div>
	);
}
