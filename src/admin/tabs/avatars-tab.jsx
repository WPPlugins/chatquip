/**
 * Avatar settings tab.
 */

import { __ } from '@wordpress/i18n';
import { Section } from '../components/fields';
import ImageField from '../components/image-field';

export default function AvatarsTab( { settings, update } ) {
	return (
		<>
			<Section
				title={ __( 'Chatbot avatar', 'chatquip' ) }
				description={ __(
					'Shown in the chat header and beside bot replies.',
					'chatquip'
				) }
			>
				<ImageField
					label={ __( 'Bot image', 'chatquip' ) }
					value={ settings.avatars.bot }
					onChange={ ( value ) => update( 'avatars.bot', value ) }
					description={ __(
						'Recommended: a square image, at least 256 × 256 px. When empty, a neutral assistant icon is used.',
						'chatquip'
					) }
				/>
			</Section>

			<Section
				title={ __( 'Visitor avatar', 'chatquip' ) }
				description={ __(
					'Shown beside messages sent by the visitor.',
					'chatquip'
				) }
			>
				<ImageField
					label={ __( 'Visitor image', 'chatquip' ) }
					value={ settings.avatars.user }
					onChange={ ( value ) => update( 'avatars.user', value ) }
					variant="user"
					description={ __(
						'Optional. When empty, a generic visitor icon is displayed. Images come from the WordPress Media Library.',
						'chatquip'
					) }
				/>
			</Section>
		</>
	);
}
