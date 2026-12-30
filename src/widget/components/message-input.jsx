/**
 * Composer: auto-growing textarea + send button.
 */

import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SendIcon } from './icons';

const DEFAULT_MAX_LENGTH = 2000;

function normalizeLimit( value ) {
	const limit = Number( value );

	return Number.isFinite( limit ) && limit >= 1
		? Math.floor( limit )
		: DEFAULT_MAX_LENGTH;
}

export default function MessageInput( {
	onSend,
	placeholder,
	busy,
	active,
	maxLength,
} ) {
	const [ value, setValue ] = useState( '' );
	const inputRef = useRef( null );
	const counterId = `aicbio-counter-${ useId().replace( /[^a-zA-Z0-9_-]/g, '' ) }`;
	const limit = normalizeLimit( maxLength );
	const count = value.length;
	const atLimit = count >= limit;
	const overLimit = count > limit;

	useEffect( () => {
		if ( ! active ) {
			return undefined;
		}

		const timer = window.setTimeout( () => inputRef.current?.focus(), 120 );

		return () => window.clearTimeout( timer );
	}, [ active ] );

	useEffect( () => {
		const element = inputRef.current;

		if ( ! element ) {
			return;
		}

		element.style.height = 'auto';
		element.style.height = `${ Math.min( element.scrollHeight, 96 ) }px`;
	}, [ value ] );

	// Keep the draft valid if the administrator lowers the limit while the
	// widget is open.
	useEffect( () => {
		setValue( ( previous ) =>
			previous.length > limit ? previous.slice( 0, limit ) : previous
		);
	}, [ limit ] );

	const submit = () => {
		const text = value.trim();

		if ( ! text || busy || text.length > limit ) {
			return;
		}

		setValue( '' );
		onSend( text );
	};

	const handleChange = ( event ) => {
		setValue( event.target.value.slice( 0, limit ) );
	};

	const handleKeyDown = ( event ) => {
		if ( event.nativeEvent?.isComposing ) {
			return;
		}

		if ( event.key === 'Enter' && ! event.shiftKey ) {
			event.preventDefault();
			submit();
		}
	};

	return (
		<form
			className="aicbio-composer"
			onSubmit={ ( event ) => {
				event.preventDefault();
				submit();
			} }
		>
			<textarea
				ref={ inputRef }
				className="aicbio-composer__input"
				rows={ 1 }
				value={ value }
				placeholder={ placeholder }
				onChange={ handleChange }
				onKeyDown={ handleKeyDown }
				aria-label={ placeholder || __( 'Message', 'chatquip' ) }
				aria-describedby={ counterId }
				maxLength={ limit }
			/>
			<div
				id={ counterId }
				className={ `aicbio-composer__counter${ atLimit ? ' is-at-limit' : '' }` }
			>
				{ sprintf(
					/* translators: 1: current character count, 2: maximum characters. */
					__( '%1$s / %2$s characters', 'chatquip' ),
					count.toLocaleString(),
					limit.toLocaleString()
				) }
			</div>
			<button
				type="submit"
				className="aicbio-composer__send"
				disabled={ ! value.trim() || busy || overLimit }
				aria-label={ __( 'Send message', 'chatquip' ) }
			>
				<SendIcon />
			</button>
		</form>
	);
}
