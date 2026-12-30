/**
 * AI provider settings tab.
 */

import { useEffect, useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Field, Section } from '../components/fields';

const STATUS_LABELS = {
	connected: __( 'Connected', 'chatquip' ),
	failed: __( 'Failed', 'chatquip' ),
	not_configured: __( 'Not Configured', 'chatquip' ),
	untested: __( 'Not Tested', 'chatquip' ),
	demo: __( 'Demo', 'chatquip' ),
};

function StatusBadge( { status } ) {
	const key = STATUS_LABELS[ status ] ? status : 'not_configured';

	return (
		<span className={ `aicbio-ai-status aicbio-ai-status--${ key }` }>
			<span className="aicbio-ai-status__dot" aria-hidden="true" />
			{ STATUS_LABELS[ key ] }
		</span>
	);
}

function providerForKeyStatus( provider ) {
	if ( provider.core ) {
		if ( provider.status === 'connected' ) {
			return __( 'Configured in Settings → Connectors', 'chatquip' );
		}

		if ( provider.status === 'failed' ) {
			return __( 'Check Settings → Connectors', 'chatquip' );
		}

		return __( 'Configure in Settings → Connectors', 'chatquip' );
	}

	if ( provider.id === 'mock' ) {
		return __( 'No API key required', 'chatquip' );
	}

	if ( ! provider.managed ) {
		return __( 'Managed by another plugin', 'chatquip' );
	}

	return provider.hasKey
		? __( 'API key saved', 'chatquip' )
		: __( 'No API key', 'chatquip' );
}

export default function AiProviderTab( {
	ai,
	busy,
	onSelect,
	onSaveKey,
	onTest,
	onRemoveKey,
} ) {
	const keyInputId = useId();
	const keyRequiredId = useId();
	const [ keyDraft, setKeyDraft ] = useState( '' );
	const [ keyVisible, setKeyVisible ] = useState( false );
	const [ confirmRemove, setConfirmRemove ] = useState( false );

	const providers = ai?.providers || [];
	const activeId = ai?.active || '';
	const activeProvider =
		providers.find( ( provider ) => provider.id === activeId ) || null;

	useEffect( () => {
		setKeyDraft( '' );
		setKeyVisible( false );
		setConfirmRemove( false );
	}, [ activeId ] );

	const isBusy = !! busy;
	const saving = busy === `save:${ activeId }`;
	const testing = busy === `test:${ activeId }`;
	const removing = busy === `remove:${ activeId }`;

	const handleSave = async () => {
		if ( ! activeProvider || ! keyDraft.trim() ) {
			return;
		}

		const saved = await onSaveKey( activeProvider.id, keyDraft.trim() );

		if ( saved ) {
			setKeyDraft( '' );
			setKeyVisible( false );
		}
	};

	const handleRemove = async () => {
		if ( ! activeProvider || ! confirmRemove ) {
			return;
		}

		const removed = await onRemoveKey( activeProvider.id );

		if ( removed ) {
			setConfirmRemove( false );
		}
	};

	return (
		<>
			<Section
				title={ __( 'Active AI provider', 'chatquip' ) }
				description={ __(
					'Only the selected provider receives chat requests. All other providers stay inactive, even when they have a saved key.',
					'chatquip'
				) }
			>
				<div
					className={ `aicbio-ai-banner aicbio-ai-banner--${
						activeProvider?.status || 'not_configured'
					}` }
				>
					<div className="aicbio-ai-banner__text">
						<span className="aicbio-ai-banner__eyebrow">
							{ __( 'Currently active', 'chatquip' ) }
						</span>
						<strong className="aicbio-ai-banner__name">
							{ ai?.activeLabel ||
								__( 'Unknown provider', 'chatquip' ) }
						</strong>
						<p className="aicbio-ai-banner__message">
							{ activeProvider?.statusMessage ||
								__(
									'Choose a provider below to start configuring it.',
									'chatquip'
								) }
						</p>
						{ activeProvider?.testedAt && (
							<p className="aicbio-ai-banner__tested">
								{ sprintf(
									/* translators: %s: date and time. */
									__( 'Last tested: %s', 'chatquip' ),
									activeProvider.testedAt
								) }
							</p>
						) }
					</div>
					<StatusBadge
						status={ activeProvider?.status || 'not_configured' }
					/>
				</div>
			</Section>

			<Section
				title={ __( 'Choose a provider', 'chatquip' ) }
				description={ __(
					'Selecting a provider activates it immediately. On WordPress 7.0+, the WordPress AI Client is recommended; direct provider adapters remain available as a fallback.',
					'chatquip'
				) }
			>
				<div className="aicbio-provider-grid">
					{ providers.map( ( provider ) => {
						const isActive = provider.id === activeId;
						const selecting = busy === `select:${ provider.id }`;

						return (
							<button
								key={ provider.id }
								type="button"
								className={ `aicbio-provider-card${
									isActive ? ' is-active' : ''
								}` }
								aria-pressed={ isActive }
								disabled={ isBusy }
								onClick={ () => {
									if ( ! isActive ) {
										onSelect( provider.id );
									}
								} }
							>
								<span className="aicbio-provider-card__head">
									<span className="aicbio-provider-card__name">
										{ provider.label }
									</span>
									<StatusBadge status={ provider.status } />
								</span>
								<span className="aicbio-provider-card__description">
									{ provider.description }
								</span>
								{ provider.model && (
									<code className="aicbio-provider-card__model">
										{ provider.model }
									</code>
								) }
								<span className="aicbio-provider-card__footer">
									<span>
										{ providerForKeyStatus( provider ) }
									</span>
									{ isActive && (
										<span className="aicbio-provider-card__active">
											{ selecting
												? __(
														'Activating…',
														'chatquip'
													)
												: __(
														'Active',
														'chatquip'
													) }
										</span>
									) }
								</span>
							</button>
						);
					} ) }
				</div>
			</Section>

			{ activeProvider?.core && (
				<Section
					title={ __( 'WordPress AI Client', 'chatquip' ) }
					description={ __(
						'ChatQuip uses the AI provider configured for your site. No API key is stored by this plugin.',
						'chatquip'
					) }
				>
					<p className="aicbio-description">
						{ __(
							'Configure the provider once under Settings → Connectors. The WordPress AI Client chooses a compatible model from the site configuration.',
							'chatquip'
						) }
					</p>

					<div className="aicbio-ai-actions">
						<button
							type="button"
							className="aicbio-btn aicbio-btn--primary"
							onClick={ () => onTest( activeProvider.id ) }
							disabled={ isBusy }
						>
							{ testing
								? __( 'Testing…', 'chatquip' )
								: __( 'Test connection', 'chatquip' ) }
						</button>

						{ activeProvider.docsUrl && (
							<a
								className="aicbio-btn aicbio-btn--ghost"
								href={ activeProvider.docsUrl }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Open Settings → Connectors',
									'chatquip'
								) }
							</a>
						) }
					</div>

					<div
						className={ `aicbio-ai-result aicbio-ai-result--${
							activeProvider.status || 'not_configured'
						}` }
						role="status"
						aria-live="polite"
					>
						<strong>
							{ STATUS_LABELS[ activeProvider.status ] ||
								STATUS_LABELS.not_configured }
						</strong>
						<span>{ activeProvider.statusMessage }</span>
						{ activeProvider.testedAt && (
							<span className="aicbio-ai-result__time">
								{ sprintf(
									/* translators: %s: date and time. */
									__( 'Last tested: %s', 'chatquip' ),
									activeProvider.testedAt
								) }
							</span>
						) }
					</div>
				</Section>
			) }

			{ activeProvider?.managed && (
				<Section
					title={ sprintf(
						/* translators: %s: AI provider name. */
						__( '%s API key', 'chatquip' ),
						activeProvider.label
					) }
					description={ __(
						'The key is sent only to this WordPress site and stored encrypted. It is never included in frontend pages or REST responses.',
						'chatquip'
					) }
				>
					<Field
						label={ __( 'API key', 'chatquip' ) }
						htmlFor={ keyInputId }
						help={
							activeProvider.hasKey
								? __(
										'A key is already saved. Enter a new key only if you want to replace it.',
										'chatquip'
									)
								: __(
										'Paste the API key from your provider dashboard.',
										'chatquip'
									)
						}
					>
						<div className="aicbio-key-field">
							<input
								id={ keyInputId }
								className="aicbio-input"
								type={ keyVisible ? 'text' : 'password' }
								value={ keyDraft }
								placeholder={
									activeProvider.hasKey
										? __(
												'••••••••••••••••',
												'chatquip'
											)
										: __(
												'Paste your API key',
												'chatquip'
											)
								}
								autoComplete="new-password"
								spellCheck={ false }
								onChange={ ( event ) =>
									setKeyDraft( event.target.value )
								}
							/>
							<button
								type="button"
								className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
								onClick={ () =>
									setKeyVisible( ( visible ) => ! visible )
								}
								aria-pressed={ keyVisible }
							>
								{ keyVisible
									? __( 'Hide', 'chatquip' )
									: __( 'Show', 'chatquip' ) }
							</button>
						</div>
					</Field>

					<div className="aicbio-ai-actions">
						<button
							type="button"
							className="aicbio-btn aicbio-btn--primary"
							onClick={ handleSave }
							disabled={ ! keyDraft.trim() || isBusy }
						>
							{ saving
								? __( 'Saving…', 'chatquip' )
								: __( 'Save API key', 'chatquip' ) }
						</button>
						<button
							type="button"
							className="aicbio-btn aicbio-btn--ghost"
							onClick={ () => onTest( activeProvider.id ) }
							disabled={ ! activeProvider.hasKey || isBusy }
							aria-describedby={
								! activeProvider.hasKey
									? keyRequiredId
									: undefined
							}
							title={
								! activeProvider.hasKey
									? __(
											'Save an API key first',
											'chatquip'
										)
									: undefined
							}
						>
							{ testing
								? __( 'Testing…', 'chatquip' )
								: __( 'Test connection', 'chatquip' ) }
						</button>
						{ activeProvider.hasKey && ! confirmRemove && (
							<button
								type="button"
								className="aicbio-btn aicbio-btn--link"
								onClick={ () => setConfirmRemove( true ) }
								disabled={ isBusy }
							>
								{ __( 'Remove key', 'chatquip' ) }
							</button>
						) }
						{ activeProvider.hasKey && confirmRemove && (
							<>
								<button
									type="button"
									className="aicbio-btn aicbio-btn--link"
									onClick={ handleRemove }
									disabled={ isBusy }
								>
									{ removing
										? __( 'Removing…', 'chatquip' )
										: __(
												'Confirm removal',
												'chatquip'
											) }
								</button>
								<button
									type="button"
									className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
									onClick={ () => setConfirmRemove( false ) }
									disabled={ isBusy }
								>
									{ __( 'Cancel', 'chatquip' ) }
								</button>
							</>
						) }
					</div>

					{ ! activeProvider.hasKey && (
						<div
							id={ keyRequiredId }
							className="aicbio-note aicbio-note--warning"
							role="status"
						>
							{ __(
								'Save an API key before testing the connection. Test connection stays disabled until a key is stored on the server.',
								'chatquip'
							) }
						</div>
					) }

					<div
						className={ `aicbio-ai-result aicbio-ai-result--${
							activeProvider.status || 'not_configured'
						}` }
						role="status"
						aria-live="polite"
					>
						<strong>
							{ STATUS_LABELS[ activeProvider.status ] ||
								STATUS_LABELS.not_configured }
						</strong>
						<span>{ activeProvider.statusMessage }</span>
						{ activeProvider.testedAt && (
							<span className="aicbio-ai-result__time">
								{ sprintf(
									/* translators: %s: date and time. */
									__( 'Last tested: %s', 'chatquip' ),
									activeProvider.testedAt
								) }
							</span>
						) }
					</div>

					{ activeProvider.docsUrl && (
						<p className="aicbio-field__help">
							{ __( 'Get an API key:', 'chatquip' ) }{ ' ' }
							<a
								href={ activeProvider.docsUrl }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ activeProvider.label }
							</a>
						</p>
					) }

					{ activeProvider.hasKey && keyDraft.trim() && (
						<div className="aicbio-note">
							{ __(
								'Save the new key before testing the connection. The test always uses the key stored on the server.',
								'chatquip'
							) }
						</div>
					) }
				</Section>
			) }

			{ activeProvider && ! activeProvider.managed && ! activeProvider.core && (
				<Section
					title={ __( 'Provider configuration', 'chatquip' ) }
					description={ activeProvider.statusMessage }
				>
					{ activeId === 'mock' ? (
						<p className="aicbio-description">
							{ __(
								'Demo mode answers with the canned replies configured under Advanced → Demo replies. No external AI service is contacted. Choose one of the AI providers above to enable real conversations.',
								'chatquip'
							) }
						</p>
					) : (
						<p className="aicbio-description">
							{ __(
								'This provider was registered by another plugin and manages its own credentials.',
								'chatquip'
							) }
						</p>
					) }
				</Section>
			) }

			<Section
				title={ __( 'How provider routing works', 'chatquip' ) }
				description={ __(
					'ChatQuip – AI Website Assistant keeps the provider integration modular and server-side.',
					'chatquip'
				) }
			>
				<ul className="aicbio-ai-list">
					<li>
						{ __(
							'On WordPress 7.0+, the WordPress AI Client routes requests through the provider configured under Settings → Connectors. On older versions, or when a direct adapter is selected, PHP calls that provider server-side.',
							'chatquip'
						) }
					</li>
					<li>
						{ __(
							'The WordPress AI Client manages its own credentials. Direct provider keys are stored encrypted by this plugin and never reach the browser.',
							'chatquip'
						) }
					</li>
					<li>
						{ __(
							'Switching providers updates the active configuration immediately and preserves every previously saved key.',
							'chatquip'
						) }
					</li>
					<li>
						{ __(
							'Inactive providers are not called. Connection tests are only sent to the provider you test.',
							'chatquip'
						) }
					</li>
				</ul>
			</Section>
		</>
	);
}
