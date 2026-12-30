/**
 * AI context editor tab.
 */

import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Section } from '../components/fields';

function characterCount( value ) {
	if ( typeof value !== 'string' ) {
		return 0;
	}

	return Array.from( value ).length;
}

export default function AiContextTab( { aiContext } ) {
	const [ confirmRestore, setConfirmRestore ] = useState( false );
	const {
		draft,
		defaultContext,
		maxLength,
		isDefault,
		busy,
		feedback,
		dirty,
		updateDraft,
		save,
		restoreDefault,
	} = aiContext;

	useEffect( () => {
		setConfirmRestore( false );
	}, [ draft, defaultContext ] );

	const count = characterCount( draft );
	const limit = maxLength || 10000;
	const canRestore = ! isDefault || draft !== defaultContext;
	const saving = busy === 'save';
	const restoring = busy === 'reset';

	const handleRestore = async () => {
		if ( ! confirmRestore ) {
			setConfirmRestore( true );
			return;
		}

		const restored = await restoreDefault();

		if ( restored ) {
			setConfirmRestore( false );
		}
	};

	return (
		<>
			<Section
				title={ __( 'AI context', 'chatquip' ) }
				description={ __(
					'Define the chatbot’s role, personality, tone, response style and boundaries. This context is sent as the system instruction to the active AI provider.',
					'chatquip'
				) }
			>
				<div className="aicbio-context-toolbar">
					<span className="aicbio-field__label">
						{ __( 'System instructions', 'chatquip' ) }
					</span>
					<span
						className={ `aicbio-context-count${ count > limit ? ' is-over' : '' }` }
					>
						{ sprintf(
							/* translators: 1: current character count, 2: maximum characters. */
							__( '%1$s / %2$s characters', 'chatquip' ),
							count.toLocaleString(),
							limit.toLocaleString()
						) }
					</span>
				</div>

				<textarea
					className="aicbio-textarea aicbio-context-editor"
					rows={ 16 }
					value={ draft }
					maxLength={ limit }
					spellCheck
					onChange={ ( event ) => updateDraft( event.target.value ) }
					aria-label={ __( 'AI context', 'chatquip' ) }
				/>

				<div className="aicbio-ai-actions">
					<button
						type="button"
						className="aicbio-btn aicbio-btn--primary"
						onClick={ save }
						disabled={ ! dirty || !! busy }
					>
						{ saving
							? __( 'Saving…', 'chatquip' )
							: __( 'Save Changes', 'chatquip' ) }
					</button>

					{ ! confirmRestore && (
						<button
							type="button"
							className="aicbio-btn aicbio-btn--ghost"
							onClick={ handleRestore }
							disabled={ !! busy || ! canRestore }
						>
							{ __( 'Restore Default', 'chatquip' ) }
						</button>
					) }

					{ confirmRestore && (
						<>
							<button
								type="button"
								className="aicbio-btn aicbio-btn--link"
								onClick={ handleRestore }
								disabled={ !! busy }
							>
								{ restoring
									? __( 'Restoring…', 'chatquip' )
									: __(
											'Confirm restore default',
											'chatquip'
										) }
							</button>
							<button
								type="button"
								className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
								onClick={ () => setConfirmRestore( false ) }
								disabled={ !! busy }
							>
								{ __( 'Cancel', 'chatquip' ) }
							</button>
						</>
					) }
				</div>

				{ feedback && (
					<div
						className={ `aicbio-context-feedback aicbio-context-feedback--${ feedback.type }` }
						role="status"
						aria-live="polite"
					>
						{ feedback.message }
					</div>
				) }

				<div className="aicbio-note">
					{ __(
						'The AI context is saved independently of presentation settings and is retained when you switch AI providers. It is sent as a system instruction, kept separate from visitor messages, and used for every new conversation. If the field is empty, the default context is used automatically.',
						'chatquip'
					) }
				</div>
			</Section>

			<Section
				title={ __( 'Default context', 'chatquip' ) }
				description={ __(
					'Restore this predefined context at any time to return the chatbot to its original behavior.',
					'chatquip'
				) }
			>
				<pre className="aicbio-context-preview">{ defaultContext }</pre>
			</Section>
		</>
	);
}
