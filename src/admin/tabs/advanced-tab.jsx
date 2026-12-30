/**
 * Advanced settings tab.
 */

import { __, sprintf } from '@wordpress/i18n';
import { Section, TextAreaField } from '../components/fields';

export default function AdvancedTab( {
	settings,
	update,
	aiLabel,
	onManageProviders,
} ) {
	return (
		<>
			<Section
				title={ __( 'AI provider', 'chatquip' ) }
				description={ __(
					'Provider selection and API keys are managed in the AI Provider tab.',
					'chatquip'
				) }
			>
				<p className="aicbio-description">
					{ sprintf(
						/* translators: %s: AI provider name. */
						__( 'Active provider: %s.', 'chatquip' ),
						aiLabel || __( 'Unknown provider', 'chatquip' )
					) }
				</p>
				<div>
					<button
						type="button"
						className="aicbio-btn aicbio-btn--ghost"
						onClick={ onManageProviders }
					>
						{ __( 'Manage AI providers', 'chatquip' ) }
					</button>
				</div>
				<div className="aicbio-note">
					{ __(
						'Only the active provider handles messages. Switching providers preserves every saved API key. Additional provider adapters can be registered through the aicbio_providers filter.',
						'chatquip'
					) }
				</div>
			</Section>

			{ settings.provider === 'mock' && (
				<Section
					title={ __( 'Demo replies', 'chatquip' ) }
					description={ __(
						'The built-in demo provider lets you test the full chat experience without an AI connection.',
						'chatquip'
					) }
				>
					<TextAreaField
						label={ __( 'Reply templates', 'chatquip' ) }
						value={ settings.mock_reply }
						onChange={ ( value ) => update( 'mock_reply', value ) }
						rows={ 4 }
						maxLength={ 1000 }
						help={ __(
							'One reply per line. A random line is used for each message. Use {message} to echo the visitor’s text.',
							'chatquip'
						) }
					/>
				</Section>
			) }

			<Section
				title={ __( 'Endpoint protection', 'chatquip' ) }
				description={ __(
					'The chat endpoint is public by design, so it is rate limited.',
					'chatquip'
				) }
			>
				<p className="aicbio-description">
					{ __(
						'By default, each visitor can send up to 30 messages per minute. Adjust the limit with the aicbio_rate_limit filter, and the window with aicbio_rate_limit_window.',
						'chatquip'
					) }
				</p>
			</Section>
		</>
	);
}
