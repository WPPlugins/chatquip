/**
 * Color input with picker, hex field and live sync.
 */

import { useEffect, useState } from '@wordpress/element';

const HEX_PATTERN = /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/;

function normalizeForPicker( value ) {
	if ( ! HEX_PATTERN.test( value || '' ) ) {
		return '#000000';
	}

	if ( value.length === 4 ) {
		return `#${ value[ 1 ] }${ value[ 1 ] }${ value[ 2 ] }${ value[ 2 ] }${ value[ 3 ] }${ value[ 3 ] }`.toLowerCase();
	}

	return value.toLowerCase();
}

export default function ColorField( { label, value, onChange, help } ) {
	const [ text, setText ] = useState( value );

	useEffect( () => {
		setText( value );
	}, [ value ] );

	const handleText = ( next ) => {
		setText( next );

		if ( HEX_PATTERN.test( next ) ) {
			onChange( next.toLowerCase() );
		}
	};

	const handleBlur = () => {
		if ( ! HEX_PATTERN.test( text ) ) {
			setText( value );
		}
	};

	return (
		<div className="aicbio-field">
			<span className="aicbio-field__label">{ label }</span>
			<div className="aicbio-color">
				<span
					className="aicbio-color__swatch"
					style={ { backgroundColor: normalizeForPicker( value ) } }
				>
					<input
						type="color"
						className="aicbio-color__picker"
						value={ normalizeForPicker( value ) }
						onChange={ ( event ) => onChange( event.target.value ) }
						aria-label={ label }
					/>
				</span>
				<input
					type="text"
					className="aicbio-input aicbio-color__hex"
					value={ text }
					onChange={ ( event ) => handleText( event.target.value ) }
					onBlur={ handleBlur }
					spellCheck="false"
					autoComplete="off"
					aria-label={ `${ label } hex value` }
				/>
			</div>
			{ help && <p className="aicbio-field__help">{ help }</p> }
		</div>
	);
}
