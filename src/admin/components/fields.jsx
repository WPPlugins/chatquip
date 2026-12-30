/**
 * Shared form primitives for the settings screen.
 */

import { useId } from '@wordpress/element';

function useFieldId( id ) {
	const generated = useId();

	return id || `aicbio-field-${ generated.replace( /[^a-zA-Z0-9_-]/g, '' ) }`;
}

export function Section( { title, description, children, className = '' } ) {
	return (
		<section className={ `aicbio-section ${ className }` }>
			{ ( title || description ) && (
				<header className="aicbio-section__header">
					{ title && (
						<h2 className="aicbio-section__title">{ title }</h2>
					) }
					{ description && (
						<p className="aicbio-section__description">
							{ description }
						</p>
					) }
				</header>
			) }
			<div className="aicbio-section__body">{ children }</div>
		</section>
	);
}

export function Field( { label, help, htmlFor, children, className = '' } ) {
	return (
		<div className={ `aicbio-field ${ className }` }>
			{ label &&
				( htmlFor ? (
					<label className="aicbio-field__label" htmlFor={ htmlFor }>
						{ label }
					</label>
				) : (
					<span className="aicbio-field__label">{ label }</span>
				) ) }
			<div className="aicbio-field__control">{ children }</div>
			{ help && <p className="aicbio-field__help">{ help }</p> }
		</div>
	);
}

export function TextField( {
	label,
	value,
	onChange,
	help,
	placeholder,
	id,
	type = 'text',
	maxLength,
} ) {
	const fieldId = useFieldId( id );

	return (
		<Field label={ label } help={ help } htmlFor={ fieldId }>
			<input
				id={ fieldId }
				className="aicbio-input"
				type={ type }
				value={ value ?? '' }
				placeholder={ placeholder }
				maxLength={ maxLength }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
		</Field>
	);
}

export function TextAreaField( {
	label,
	value,
	onChange,
	help,
	placeholder,
	id,
	rows = 3,
	maxLength,
} ) {
	const fieldId = useFieldId( id );

	return (
		<Field label={ label } help={ help } htmlFor={ fieldId }>
			<textarea
				id={ fieldId }
				className="aicbio-textarea"
				rows={ rows }
				value={ value ?? '' }
				placeholder={ placeholder }
				maxLength={ maxLength }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
		</Field>
	);
}

export function SelectField( { label, value, onChange, options, help, id } ) {
	const fieldId = useFieldId( id );

	return (
		<Field label={ label } help={ help } htmlFor={ fieldId }>
			<select
				id={ fieldId }
				className="aicbio-select"
				value={ value }
				onChange={ ( event ) => onChange( event.target.value ) }
			>
				{ options.map( ( option ) => (
					<option key={ option.value } value={ option.value }>
						{ option.label }
					</option>
				) ) }
			</select>
		</Field>
	);
}

export function NumberField( {
	label,
	value,
	onChange,
	help,
	id,
	min,
	max,
	suffix,
} ) {
	const fieldId = useFieldId( id );

	return (
		<Field label={ label } help={ help } htmlFor={ fieldId }>
			<div className="aicbio-input-affix">
				<input
					id={ fieldId }
					className="aicbio-input"
					type="number"
					value={ value ?? 0 }
					min={ min }
					max={ max }
					onChange={ ( event ) =>
						onChange(
							event.target.value === ''
								? 0
								: Number( event.target.value )
						)
					}
				/>
				{ suffix && (
					<span className="aicbio-input-affix__suffix">
						{ suffix }
					</span>
				) }
			</div>
		</Field>
	);
}

export function RangeField( {
	label,
	value,
	onChange,
	help,
	id,
	min,
	max,
	step = 1,
	suffix,
} ) {
	const fieldId = useFieldId( id );

	return (
		<Field label={ label } help={ help } htmlFor={ fieldId }>
			<div className="aicbio-range">
				<input
					id={ fieldId }
					className="aicbio-range__input"
					type="range"
					min={ min }
					max={ max }
					step={ step }
					value={ value ?? 0 }
					onChange={ ( event ) =>
						onChange( Number( event.target.value ) )
					}
				/>
				<span className="aicbio-range__value">
					{ value }
					{ suffix }
				</span>
			</div>
		</Field>
	);
}

export function ToggleField( { label, description, checked, onChange } ) {
	return (
		<div className="aicbio-toggle-field">
			<div className="aicbio-toggle-field__text">
				<span className="aicbio-field__label">{ label }</span>
				{ description && (
					<p className="aicbio-field__help">{ description }</p>
				) }
			</div>
			<button
				type="button"
				role="switch"
				aria-checked={ !! checked }
				aria-label={ label }
				className={ `aicbio-switch${ checked ? ' is-on' : '' }` }
				onClick={ () => onChange( ! checked ) }
			>
				<span className="aicbio-switch__thumb" />
			</button>
		</div>
	);
}
