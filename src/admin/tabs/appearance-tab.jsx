/**
 * Appearance settings tab.
 */

import { __ } from '@wordpress/i18n';
import ColorField from '../components/color-field';
import { NumberField, RangeField, Section } from '../components/fields';

function ColorGroup( { title, children } ) {
	return (
		<div className="aicbio-fieldset">
			<h3 className="aicbio-fieldset__title">{ title }</h3>
			<div className="aicbio-color-grid">{ children }</div>
		</div>
	);
}

export default function AppearanceTab( { settings, update, updateColor } ) {
	const colors = settings.colors;

	return (
		<>
			<Section
				title={ __( 'Position', 'chatquip' ) }
				description={ __(
					'Choose the corner where the launcher sits.',
					'chatquip'
				) }
			>
				<div
					className="aicbio-position"
					role="group"
					aria-label={ __( 'Chatbot position', 'chatquip' ) }
				>
					{ [
						{
							value: 'right',
							label: __( 'Bottom right', 'chatquip' ),
						},
						{
							value: 'left',
							label: __( 'Bottom left', 'chatquip' ),
						},
					].map( ( option ) => (
						<button
							key={ option.value }
							type="button"
							className={ `aicbio-position__option${
								settings.position === option.value
									? ' is-active'
									: ''
							}` }
							aria-pressed={ settings.position === option.value }
							onClick={ () => update( 'position', option.value ) }
						>
							<span
								className={ `aicbio-position__mock aicbio-position__mock--${ option.value }` }
								aria-hidden="true"
							>
								<span className="aicbio-position__mock-window" />
								<span className="aicbio-position__mock-button" />
							</span>
							<span>{ option.label }</span>
						</button>
					) ) }
				</div>
			</Section>

			<Section
				title={ __( 'Colors', 'chatquip' ) }
				description={ __(
					'Fine-tune every surface of the widget.',
					'chatquip'
				) }
			>
				<ColorGroup title={ __( 'Brand', 'chatquip' ) }>
					<ColorField
						label={ __( 'Primary', 'chatquip' ) }
						value={ colors.primary }
						onChange={ ( value ) =>
							updateColor( 'primary', value )
						}
					/>
					<ColorField
						label={ __( 'Secondary', 'chatquip' ) }
						value={ colors.secondary }
						onChange={ ( value ) =>
							updateColor( 'secondary', value )
						}
					/>
				</ColorGroup>

				<ColorGroup title={ __( 'Window', 'chatquip' ) }>
					<ColorField
						label={ __( 'Background', 'chatquip' ) }
						value={ colors.background }
						onChange={ ( value ) =>
							updateColor( 'background', value )
						}
					/>
					<ColorField
						label={ __( 'Text', 'chatquip' ) }
						value={ colors.text }
						onChange={ ( value ) => updateColor( 'text', value ) }
					/>
				</ColorGroup>

				<ColorGroup title={ __( 'Header', 'chatquip' ) }>
					<ColorField
						label={ __( 'Header background', 'chatquip' ) }
						value={ colors.header_bg }
						onChange={ ( value ) =>
							updateColor( 'header_bg', value )
						}
					/>
					<ColorField
						label={ __( 'Header text', 'chatquip' ) }
						value={ colors.header_text }
						onChange={ ( value ) =>
							updateColor( 'header_text', value )
						}
					/>
				</ColorGroup>

				<ColorGroup title={ __( 'Messages', 'chatquip' ) }>
					<ColorField
						label={ __( 'Visitor bubble', 'chatquip' ) }
						value={ colors.user_bubble }
						onChange={ ( value ) =>
							updateColor( 'user_bubble', value )
						}
					/>
					<ColorField
						label={ __( 'Visitor text', 'chatquip' ) }
						value={ colors.user_text }
						onChange={ ( value ) =>
							updateColor( 'user_text', value )
						}
					/>
					<ColorField
						label={ __( 'Bot bubble', 'chatquip' ) }
						value={ colors.bot_bubble }
						onChange={ ( value ) =>
							updateColor( 'bot_bubble', value )
						}
					/>
					<ColorField
						label={ __( 'Bot text', 'chatquip' ) }
						value={ colors.bot_text }
						onChange={ ( value ) =>
							updateColor( 'bot_text', value )
						}
					/>
				</ColorGroup>

				<ColorGroup title={ __( 'Launcher', 'chatquip' ) }>
					<ColorField
						label={ __( 'Button', 'chatquip' ) }
						value={ colors.button }
						onChange={ ( value ) => updateColor( 'button', value ) }
					/>
					<ColorField
						label={ __( 'Button icon', 'chatquip' ) }
						value={ colors.button_icon }
						onChange={ ( value ) =>
							updateColor( 'button_icon', value )
						}
					/>
				</ColorGroup>
			</Section>

			<Section
				title={ __( 'Shape & size', 'chatquip' ) }
				description={ __(
					'Adjust the chat window geometry.',
					'chatquip'
				) }
			>
				<RangeField
					label={ __( 'Corner radius', 'chatquip' ) }
					value={ settings.radius }
					min={ 0 }
					max={ 40 }
					suffix="px"
					onChange={ ( value ) => update( 'radius', value ) }
				/>
				<div className="aicbio-grid-2">
					<NumberField
						label={ __( 'Window width', 'chatquip' ) }
						value={ settings.width }
						min={ 300 }
						max={ 480 }
						suffix="px"
						onChange={ ( value ) => update( 'width', value ) }
					/>
					<NumberField
						label={ __( 'Window height', 'chatquip' ) }
						value={ settings.height }
						min={ 420 }
						max={ 760 }
						suffix="px"
						onChange={ ( value ) => update( 'height', value ) }
					/>
				</div>
			</Section>
		</>
	);
}
