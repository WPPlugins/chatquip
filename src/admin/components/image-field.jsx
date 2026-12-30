/**
 * Media Library image picker.
 */

import { __ } from '@wordpress/i18n';
import { BotPlaceholderIcon, UserPlaceholderIcon } from './icons';

export default function ImageField( {
	label,
	description,
	value,
	onChange,
	variant = 'bot',
} ) {
	const image = value?.url ? value : null;

	const openMediaLibrary = () => {
		if ( ! window.wp?.media ) {
			return;
		}

		const frame = window.wp.media( {
			title: __( 'Select an image', 'chatquip' ),
			button: { text: __( 'Use this image', 'chatquip' ) },
			library: { type: 'image' },
			multiple: false,
		} );

		frame.on( 'select', () => {
			const attachment = frame
				.state()
				.get( 'selection' )
				.first()
				?.toJSON();

			if ( ! attachment ) {
				return;
			}

			onChange( {
				id: attachment.id,
				url: attachment.sizes?.thumbnail?.url || attachment.url,
			} );
		} );

		frame.open();
	};

	const placeholder =
		variant === 'user' ? <UserPlaceholderIcon /> : <BotPlaceholderIcon />;

	return (
		<div className="aicbio-field">
			<span className="aicbio-field__label">{ label }</span>
			<div className="aicbio-image">
				<div
					className={ `aicbio-image__preview${ image ? ' has-image' : '' }` }
				>
					{ image ? <img src={ image.url } alt="" /> : placeholder }
				</div>
				<div className="aicbio-image__actions">
					<div className="aicbio-image__buttons">
						<button
							type="button"
							className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
							onClick={ openMediaLibrary }
						>
							{ image
								? __( 'Replace image', 'chatquip' )
								: __( 'Choose image', 'chatquip' ) }
						</button>
						{ image && (
							<button
								type="button"
								className="aicbio-btn aicbio-btn--link"
								onClick={ () => onChange( { id: 0, url: '' } ) }
							>
								{ __( 'Remove', 'chatquip' ) }
							</button>
						) }
					</div>
					{ description && (
						<p className="aicbio-field__help">{ description }</p>
					) }
				</div>
			</div>
		</div>
	);
}
