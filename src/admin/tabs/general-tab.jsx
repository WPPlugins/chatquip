/**
 * General settings tab.
 */

import { __ } from '@wordpress/i18n';
import {
	NumberField,
	Section,
	TextAreaField,
	TextField,
	ToggleField,
} from '../components/fields';

export default function GeneralTab( { settings, update } ) {
	return (
		<>
			<Section
				title={ __( 'Status', 'chatquip' ) }
				description={ __(
					'Control whether the chatbot appears on your site.',
					'chatquip'
				) }
			>
				<ToggleField
					label={ __( 'Enable chatbot', 'chatquip' ) }
					description={ __(
						'When disabled, no widget assets are loaded on the front end.',
						'chatquip'
					) }
					checked={ !! settings.enabled }
					onChange={ ( value ) => update( 'enabled', value ) }
				/>
			</Section>

			<Section
				title={ __( 'Content', 'chatquip' ) }
				description={ __(
					'The words visitors see when they talk to you.',
					'chatquip'
				) }
			>
				<TextField
					label={ __( 'Display name', 'chatquip' ) }
					value={ settings.name }
					onChange={ ( value ) => update( 'name', value ) }
					maxLength={ 80 }
					help={ __( 'Shown in the chat header.', 'chatquip' ) }
				/>
				<TextAreaField
					label={ __( 'Welcome message', 'chatquip' ) }
					value={ settings.welcome_message }
					onChange={ ( value ) => update( 'welcome_message', value ) }
					rows={ 3 }
					maxLength={ 500 }
					help={ __(
						'The first message visitors see when they open the chat. Leave it empty to start without a greeting.',
						'chatquip'
					) }
				/>
				<TextField
					label={ __( 'Input placeholder', 'chatquip' ) }
					value={ settings.placeholder }
					onChange={ ( value ) => update( 'placeholder', value ) }
					maxLength={ 120 }
				/>
			</Section>

			<Section
				title={ __( 'Behavior', 'chatquip' ) }
				description={ __(
					'Small interaction details that shape the experience.',
					'chatquip'
				) }
			>
				<ToggleField
					label={ __( 'Show typing indicator', 'chatquip' ) }
					description={ __(
						'Display animated dots while the assistant is preparing a reply.',
						'chatquip'
					) }
					checked={ !! settings.typing_indicator }
					onChange={ ( value ) =>
						update( 'typing_indicator', value )
					}
				/>
				<NumberField
					label={ __( 'Message character limit', 'chatquip' ) }
					value={ settings.max_message_length }
					min={ 100 }
					max={ 5000 }
					suffix={ __( 'characters', 'chatquip' ) }
					onChange={ ( value ) =>
						update( 'max_message_length', value )
					}
					help={ __(
						'Maximum number of characters a visitor can send in one message. The composer displays a live character counter.',
						'chatquip'
					) }
				/>
				<NumberField
					label={ __( 'Auto-open delay', 'chatquip' ) }
					value={ settings.auto_open_delay }
					min={ 0 }
					max={ 60 }
					suffix={ __( 'sec', 'chatquip' ) }
					onChange={ ( value ) => update( 'auto_open_delay', value ) }
					help={ __(
						'Open the chat automatically after this many seconds. Set to 0 to keep it closed until clicked.',
						'chatquip'
					) }
				/>
				<ToggleField
					label={ __( 'Hide on mobile', 'chatquip' ) }
					description={ __(
						'Do not show the chatbot on screens narrower than 768px.',
						'chatquip'
					) }
					checked={ !! settings.hide_on_mobile }
					onChange={ ( value ) => update( 'hide_on_mobile', value ) }
				/>
			</Section>
		</>
	);
}
