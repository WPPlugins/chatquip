/**
 * Knowledge base settings tab.
 */

import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Field,
	NumberField,
	Section,
	SelectField,
	TextField,
	ToggleField,
} from '../components/fields';
import { ChevronDownIcon } from '../components/icons';

function SecretKeyField( {
	label,
	help,
	value,
	onChange,
	visible,
	onToggle,
	hasKey,
	busy,
	onSave,
	onRemove,
	confirmRemove,
	onConfirmRemove,
	onCancelRemove,
	saving,
	removing,
	savedText,
} ) {
	const inputId = useId();

	return (
		<Field label={ label } help={ help } htmlFor={ inputId }>
			<div className="aicbio-key-field">
				<input
					id={ inputId }
					className="aicbio-input"
					type={ visible ? 'text' : 'password' }
					value={ value }
					placeholder={
						hasKey
							? __( '••••••••••••••••', 'chatquip' )
							: __( 'Paste your API key', 'chatquip' )
					}
					autoComplete="new-password"
					spellCheck={ false }
					onChange={ ( event ) => onChange( event.target.value ) }
				/>
				<button
					type="button"
					className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
					onClick={ onToggle }
					aria-pressed={ visible }
				>
					{ visible
						? __( 'Hide', 'chatquip' )
						: __( 'Show', 'chatquip' ) }
				</button>
			</div>

			<div className="aicbio-ai-actions aicbio-key-actions">
				<button
					type="button"
					className="aicbio-btn aicbio-btn--primary"
					onClick={ onSave }
					disabled={ ! value.trim() || busy }
				>
					{ saving
						? __( 'Saving…', 'chatquip' )
						: __( 'Save API key', 'chatquip' ) }
				</button>

				{ hasKey && ! confirmRemove && (
					<button
						type="button"
						className="aicbio-btn aicbio-btn--link"
						onClick={ onConfirmRemove }
						disabled={ busy }
					>
						{ __( 'Remove key', 'chatquip' ) }
					</button>
				) }

				{ hasKey && confirmRemove && (
					<>
						<button
							type="button"
							className="aicbio-btn aicbio-btn--link"
							onClick={ onRemove }
							disabled={ busy }
						>
							{ removing
								? __( 'Removing…', 'chatquip' )
								: __( 'Confirm removal', 'chatquip' ) }
						</button>
						<button
							type="button"
							className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
							onClick={ onCancelRemove }
							disabled={ busy }
						>
							{ __( 'Cancel', 'chatquip' ) }
						</button>
					</>
				) }
			</div>

			{ hasKey && (
				<p className="aicbio-field__help">
					{ savedText ||
						__(
							'A key is already saved. Enter a new key only if you want to replace it.',
							'chatquip'
						) }
				</p>
			) }
		</Field>
	);
}

function sanitizeIndexName( value ) {
	return value
		.toLowerCase()
		.replace( /[^a-z0-9-]/g, '' )
		.replace( /^-+/, '' )
		.slice( 0, 45 );
}

export default function KnowledgeTab( {
	settings,
	update,
	knowledge,
	busy,
	onSaveKey,
	onRemoveKey,
	onUploadFiles,
	onDeleteFile,
	onGenerateEmbeddings,
	onReadLog,
	onStoreToPinecone,
} ) {
	const providers = knowledge?.providers || [];
	const providerId =
		settings.knowledge_embedding_provider ||
		knowledge?.activeProvider ||
		'openai';
	const selectedProvider =
		providers.find( ( provider ) => provider.value === providerId ) ||
		providers[ 0 ] ||
		null;
	const models = selectedProvider?.models || [];
	const modelId = models.some(
		( model ) => model.value === settings.knowledge_embedding_model
	)
		? settings.knowledge_embedding_model
		: selectedProvider?.defaultModel || models[ 0 ]?.value || '';

	const hasPineconeKey = !! knowledge?.keys?.pinecone;
	const embeddingKeys = knowledge?.keys?.embedding || {};
	const coreEmbeddings = !! knowledge?.coreEmbeddings;
	const hasEmbeddingKey = !! embeddingKeys[ providerId ];
	const embeddingReady = coreEmbeddings || hasEmbeddingKey;
	const indexName = ( settings.knowledge_pinecone_index || '' ).trim();
	const files = knowledge?.files || [];
	const allowedExtensions = knowledge?.allowedExtensions || [];
	const maxSize =
		knowledge?.maxUploadSizeLabel ||
		__( 'the server limit', 'chatquip' );
	const accept = allowedExtensions
		.map( ( extension ) => `.${ extension }` )
		.join( ',' );

	const [ pineconeDraft, setPineconeDraft ] = useState( '' );
	const [ pineconeVisible, setPineconeVisible ] = useState( false );
	const [ confirmRemovePinecone, setConfirmRemovePinecone ] =
		useState( false );
	const [ embeddingDraft, setEmbeddingDraft ] = useState( '' );
	const [ embeddingVisible, setEmbeddingVisible ] = useState( false );
	const [ confirmRemoveEmbedding, setConfirmRemoveEmbedding ] =
		useState( false );
	const [ confirmDelete, setConfirmDelete ] = useState( '' );
	const [ dragActive, setDragActive ] = useState( false );
	const [ embeddingRun, setEmbeddingRun ] = useState( null );
	const [ logContent, setLogContent ] = useState( '' );
	const [ logTruncated, setLogTruncated ] = useState( false );
	const [ pineconeRun, setPineconeRun ] = useState( null );
	const [ pineconeLogContent, setPineconeLogContent ] = useState( '' );
	const [ pineconeLogTruncated, setPineconeLogTruncated ] = useState( false );

	const fileInputRef = useRef( null );

	const isBusy = !! busy;
	const uploading = busy === 'upload';
	const generating = busy === 'embeddings';
	const logLoading = busy === 'log';
	const storing = busy === 'pinecone';
	const pineconeSaving = busy === 'key:pinecone';
	const pineconeRemoving = busy === 'remove:pinecone';
	const embeddingSaving = busy === 'key:embedding';
	const embeddingRemoving = busy === 'remove:embedding';
	const canGenerate =
		files.length > 0 && embeddingReady && !! modelId && ! isBusy;
	const canStore =
		files.length > 0 && hasPineconeKey && !! indexName && ! isBusy;

	const missingStore = [];

	if ( ! files.length ) {
		missingStore.push( __( 'an uploaded document', 'chatquip' ) );
	}

	if ( ! hasPineconeKey ) {
		missingStore.push( __( 'a Pinecone API key', 'chatquip' ) );
	}

	if ( ! indexName ) {
		missingStore.push( __( 'a Pinecone index name', 'chatquip' ) );
	}

	useEffect( () => {
		setEmbeddingDraft( '' );
		setEmbeddingVisible( false );
		setConfirmRemoveEmbedding( false );
	}, [ providerId ] );

	const handleProviderChange = ( value ) => {
		const next = providers.find( ( provider ) => provider.value === value );

		update( 'knowledge_embedding_provider', value );

		if (
			next &&
			! next.models.some(
				( model ) => model.value === settings.knowledge_embedding_model
			)
		) {
			update(
				'knowledge_embedding_model',
				next.defaultModel || next.models[ 0 ]?.value || ''
			);
		}
	};

	const savePinecone = async () => {
		const saved = await onSaveKey( 'pinecone', pineconeDraft.trim() );

		if ( saved ) {
			setPineconeDraft( '' );
			setPineconeVisible( false );
			setConfirmRemovePinecone( false );
		}
	};

	const removePinecone = async () => {
		const removed = await onRemoveKey( 'pinecone' );

		if ( removed ) {
			setConfirmRemovePinecone( false );
		}
	};

	const saveEmbedding = async () => {
		const saved = await onSaveKey(
			'embedding',
			embeddingDraft.trim(),
			providerId
		);

		if ( saved ) {
			setEmbeddingDraft( '' );
			setEmbeddingVisible( false );
			setConfirmRemoveEmbedding( false );
		}
	};

	const removeEmbedding = async () => {
		const removed = await onRemoveKey( 'embedding', providerId );

		if ( removed ) {
			setConfirmRemoveEmbedding( false );
		}
	};

	const uploadFiles = async ( fileList ) => {
		if ( ! fileList?.length ) {
			return;
		}

		await onUploadFiles( fileList );
	};

	const handleFileInput = async ( event ) => {
		const { files: selected } = event.target;

		await uploadFiles( selected );
		event.target.value = '';
	};

	const handleDrop = async ( event ) => {
		event.preventDefault();
		setDragActive( false );

		if ( isBusy ) {
			return;
		}

		await uploadFiles( event.dataTransfer?.files );
	};

	const handleDragOver = ( event ) => {
		event.preventDefault();

		if ( ! isBusy ) {
			setDragActive( true );
		}
	};

	const removeFile = async ( id ) => {
		const removed = await onDeleteFile( id );

		if ( removed ) {
			setConfirmDelete( '' );
		}
	};

	const generateEmbeddings = async () => {
		setEmbeddingRun( null );
		setLogContent( '' );
		setLogTruncated( false );

		const result = await onGenerateEmbeddings( providerId, modelId );

		if ( result ) {
			setEmbeddingRun( result );
		}
	};

	const viewLog = async () => {
		if ( ! embeddingRun?.log ) {
			return;
		}

		const result = await onReadLog( embeddingRun.log );

		if ( result?.content ) {
			setLogContent( result.content );
			setLogTruncated( !! result.truncated );
		}
	};

	const storeToPinecone = async () => {
		setPineconeRun( null );
		setPineconeLogContent( '' );
		setPineconeLogTruncated( false );

		const result = await onStoreToPinecone(
			providerId,
			modelId,
			indexName
		);

		if ( result ) {
			setPineconeRun( result );
		}
	};

	const viewPineconeLog = async () => {
		if ( ! pineconeRun?.log ) {
			return;
		}

		const result = await onReadLog( pineconeRun.log );

		if ( result?.content ) {
			setPineconeLogContent( result.content );
			setPineconeLogTruncated( !! result.truncated );
		}
	};

	return (
		<>
			<div className="aicbio-note">
				{ __(
					'Upload documents to build the chatbot’s knowledge base. When you store documents, ChatQuip – AI Website Assistant splits each file into chunks and sends them to the configured Pinecone document index. Indexes with a dense_vector field use the selected embedding provider; indexes with integrated embedding or full-text search let Pinecone handle the text. Keys are encrypted at rest and are never sent to the browser.',
					'chatquip'
				) }
			</div>

			{ ( ! hasPineconeKey || ! indexName ) && (
				<div className="aicbio-note aicbio-note--warning">
					{ __(
						'Add the Pinecone index name and API key. Dense-vector document indexes also need an embedding provider; integrated-embedding and full-text indexes do not.',
						'chatquip'
					) }
				</div>
			) }

			<Section
				title={ __( 'Upload files', 'chatquip' ) }
				description={ __(
					'Add the documents the chatbot should use as its knowledge base.',
					'chatquip'
				) }
			>
				<div
					className={ `aicbio-upload${ dragActive ? ' is-dragging' : '' }` }
					onDragOver={ handleDragOver }
					onDragLeave={ () => setDragActive( false ) }
					onDrop={ handleDrop }
				>
					<input
						ref={ fileInputRef }
						type="file"
						multiple
						accept={ accept }
						hidden
						onChange={ handleFileInput }
					/>
					<div className="aicbio-upload__icon" aria-hidden="true">
						↑
					</div>
					<p className="aicbio-upload__title">
						{ __(
							'Drag and drop documents here',
							'chatquip'
						) }
					</p>
					<button
						type="button"
						className="aicbio-btn aicbio-btn--ghost"
						onClick={ () => fileInputRef.current?.click() }
						disabled={ isBusy }
					>
						{ uploading
							? __( 'Uploading…', 'chatquip' )
							: __( 'Choose files', 'chatquip' ) }
					</button>
					<p className="aicbio-upload__hint">
						{ sprintf(
							/* translators: %s: maximum upload size. */
							__(
								'PDF, DOCX, TXT, Markdown or CSV. Maximum %s.',
								'chatquip'
							),
							maxSize
						) }
					</p>
				</div>

				{ files.length > 0 ? (
					<div className="aicbio-file-list">
						{ files.map( ( file ) => {
							const deleting = busy === `delete:${ file.id }`;
							const confirming = confirmDelete === file.id;
							const meta = [
								file.extension,
								file.sizeLabel,
								file.uploadedLabel,
							]
								.filter( Boolean )
								.join( ' · ' );

							return (
								<div key={ file.id } className="aicbio-file">
									<div className="aicbio-file__main">
										<span className="aicbio-file__name">
											{ file.name }
										</span>
										<span className="aicbio-file__meta">
											{ meta }
										</span>
									</div>
									<div className="aicbio-file__actions">
										{ confirming ? (
											<>
												<button
													type="button"
													className="aicbio-btn aicbio-btn--link"
													onClick={ () =>
														removeFile( file.id )
													}
													disabled={ isBusy }
												>
													{ deleting
														? __(
																'Removing…',
																'chatquip'
															)
														: __(
																'Confirm removal',
																'chatquip'
															) }
												</button>
												<button
													type="button"
													className="aicbio-btn aicbio-btn--ghost aicbio-btn--sm"
													onClick={ () =>
														setConfirmDelete( '' )
													}
													disabled={ isBusy }
												>
													{ __(
														'Cancel',
														'chatquip'
													) }
												</button>
											</>
										) : (
											<button
												type="button"
												className="aicbio-btn aicbio-btn--link"
												onClick={ () =>
													setConfirmDelete( file.id )
												}
												disabled={ isBusy }
											>
												{ __(
													'Remove',
													'chatquip'
												) }
											</button>
										) }
									</div>
								</div>
							);
						} ) }
					</div>
				) : (
					<p className="aicbio-file-empty">
						{ __(
							'No documents have been uploaded yet.',
							'chatquip'
						) }
					</p>
				) }
			</Section>

			<Section
				title={ __( 'Pinecone connection', 'chatquip' ) }
				description={ __(
					'Choose the document index where chunks are stored, then save the API key used to access it.',
					'chatquip'
				) }
			>
				<div className="aicbio-note aicbio-schema-note">
					<strong>
						{ __(
							'Your Pinecone index must use a document schema.',
							'chatquip'
						) }
					</strong>{ ' ' }
					{ __(
						'The plugin does not create the index for you. Create a document index in Pinecone first, using one of these field setups:',
						'chatquip'
					) }
					<ul className="aicbio-schema-list">
						<li>
							<strong>
								{ __(
									'Pinecone generates the embeddings (easiest):',
									'chatquip'
								) }
							</strong>{ ' ' }
							<code>chunk_text</code>{ ' ' }
							{ __(
								'as a String field with integrated embedding.',
								'chatquip'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Keyword search:', 'chatquip' ) }
							</strong>{ ' ' }
							<code>chunk_text</code>{ ' ' }
							{ __(
								'as a String field with full-text search.',
								'chatquip'
							) }
						</li>
						<li>
							<strong>
								{ __(
									'Your own vectors (advanced):',
									'chatquip'
								) }
							</strong>{ ' ' }
							<code>embedding</code>{ ' ' }
							{ __(
								'as a Dense vector field whose dimension matches the embedding model.',
								'chatquip'
							) }
						</li>
					</ul>
					<p className="aicbio-schema-list__note">
						{ __( 'You can add', 'chatquip' ) }{ ' ' }
						<code>title</code>{ ' ' }
						{ __(
							'as an optional String field with full-text search. The schema is fixed when the index is created and cannot be changed later.',
							'chatquip'
						) }
					</p>
				</div>

				<details className="aicbio-guide">
					<summary>
						<span>
							{ __(
								'How to create a Pinecone index',
								'chatquip'
							) }
						</span>
						<ChevronDownIcon className="aicbio-guide__chevron" />
					</summary>
					<div className="aicbio-guide__body">
						<ol className="aicbio-ai-list">
							<li>
								{ __(
									'Sign in to Pinecone and open your project.',
									'chatquip'
								) }
							</li>
							<li>
								{ __(
									'Go to Database → Indexes and click Create index.',
									'chatquip'
								) }
							</li>
							<li>
								{ __(
									'Enter a name using lowercase letters, numbers and hyphens, for example chatbot-knowledge.',
									'chatquip'
								) }
							</li>
							<li>
								{ __(
									'Under Schema, add the fields that match how you want to search. Use the table below as a guide.',
									'chatquip'
								) }
							</li>
						</ol>

						<p>
							{ __(
								'If you are not sure which option to choose, start with the first one. The default embedding model is fine for most sites.',
								'chatquip'
							) }
						</p>

						<div
							className="aicbio-guide__table-wrap"
							role="region"
							aria-label={ __(
								'Pinecone schema field reference',
								'chatquip'
							) }
							tabIndex={ 0 }
						>
							<table className="aicbio-guide__table">
								<caption className="aicbio-guide__caption">
									{ __(
										'Schema field reference',
										'chatquip'
									) }
								</caption>
								<colgroup>
									<col className="aicbio-guide__col-goal" />
									<col className="aicbio-guide__col-field" />
									<col className="aicbio-guide__col-type" />
									<col className="aicbio-guide__col-settings" />
								</colgroup>
								<thead>
									<tr>
										<th scope="col">
											{ __( 'Goal', 'chatquip' ) }
										</th>
										<th scope="col">
											{ __(
												'Field name',
												'chatquip'
											) }
										</th>
										<th scope="col">
											{ __(
												'Field type',
												'chatquip'
											) }
										</th>
										<th scope="col">
											{ __(
												'Settings',
												'chatquip'
											) }
										</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td>
											{ __(
												'Easiest: let Pinecone generate embeddings',
												'chatquip'
											) }
											<span className="aicbio-guide__badge">
												{ __(
													'Recommended',
													'chatquip'
												) }
											</span>
										</td>
										<td className="aicbio-guide__field">
											<code>chunk_text</code>
										</td>
										<td className="aicbio-guide__type">
											{ __( 'String', 'chatquip' ) }
										</td>
										<td>
											{ __(
												'Enable Integrated embedding and choose a model such as llama-text-embed-v2.',
												'chatquip'
											) }
										</td>
									</tr>
									<tr>
										<td>
											{ __(
												'Full-text keyword search',
												'chatquip'
											) }
										</td>
										<td className="aicbio-guide__field">
											<code>chunk_text</code>
										</td>
										<td className="aicbio-guide__type">
											{ __( 'String', 'chatquip' ) }
										</td>
										<td>
											{ __(
												'Enable Full-text search and choose the document language.',
												'chatquip'
											) }
										</td>
									</tr>
									<tr>
										<td>
											{ __(
												'Advanced: use your own embedding vectors',
												'chatquip'
											) }
										</td>
										<td className="aicbio-guide__field">
											<code>embedding</code>
										</td>
										<td className="aicbio-guide__type">
											{ __(
												'Dense vector',
												'chatquip'
											) }
										</td>
										<td>
											{ __(
												'Set the dimension to match the embedding model, for example 1536 for OpenAI text-embedding-3-small, and use cosine distance.',
												'chatquip'
											) }
										</td>
									</tr>
									<tr>
										<td>
											{ __(
												'Show document titles (optional)',
												'chatquip'
											) }
										</td>
										<td className="aicbio-guide__field">
											<code>title</code>
										</td>
										<td className="aicbio-guide__type">
											{ __( 'String', 'chatquip' ) }
										</td>
										<td>
											{ __(
												'Enable Full-text search.',
												'chatquip'
											) }
										</td>
									</tr>
								</tbody>
							</table>
						</div>

						<p>
							{ __(
								'For hybrid search, use both chunk_text with integrated embedding and a title or body field with full-text search.',
								'chatquip'
							) }
						</p>
						<p>
							{ __(
								'Click Create index and wait until the status is Ready. Copy the index name into the field below, create a Pinecone API key under API keys, paste it below, then click Store to Pinecone.',
								'chatquip'
							) }
						</p>
						<p>
							{ __( 'Need help?', 'chatquip' ) }{ ' ' }
							<a
								href="https://docs.pinecone.io/guides/indexes/create-an-index"
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Create an index in Pinecone',
									'chatquip'
								) }
							</a>
							{ ' · ' }
							<a
								href="https://docs.pinecone.io/guides/indexes/data-modeling"
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Pinecone data modeling guide',
									'chatquip'
								) }
							</a>
						</p>
					</div>
				</details>

				<TextField
					label={ __( 'Pinecone index name', 'chatquip' ) }
					value={ settings.knowledge_pinecone_index || '' }
					onChange={ ( value ) =>
						update(
							'knowledge_pinecone_index',
							sanitizeIndexName( value )
						)
					}
					maxLength={ 45 }
					placeholder="chatbot-knowledge"
					help={ __(
						'The index must already exist in your Pinecone project and use a document schema. Declare a searchable string field such as chunk_text, or a dense_vector field. Legacy vector and Records API indexes are not supported.',
						'chatquip'
					) }
				/>

				<SecretKeyField
					label={ __( 'Pinecone API key', 'chatquip' ) }
					help={ __(
						'The key is stored encrypted and is never included in frontend pages or REST responses.',
						'chatquip'
					) }
					value={ pineconeDraft }
					onChange={ setPineconeDraft }
					visible={ pineconeVisible }
					onToggle={ () =>
						setPineconeVisible( ( visible ) => ! visible )
					}
					hasKey={ hasPineconeKey }
					busy={ isBusy }
					onSave={ savePinecone }
					onRemove={ removePinecone }
					confirmRemove={ confirmRemovePinecone }
					onConfirmRemove={ () => setConfirmRemovePinecone( true ) }
					onCancelRemove={ () => setConfirmRemovePinecone( false ) }
					saving={ pineconeSaving }
					removing={ pineconeRemoving }
					savedText={ __(
						'A Pinecone key is already saved. Enter a new key only if you want to replace it.',
						'chatquip'
					) }
				/>
			</Section>

			<Section
				title={ __( 'Embeddings', 'chatquip' ) }
				description={ __(
					'Choose the embedding provider and model used for document indexes with a dense_vector field. Indexes that use integrated embedding or full-text search do not need an embedding provider.',
					'chatquip'
				) }
			>
				<div className="aicbio-grid-2">
					<SelectField
						label={ __( 'Embedding provider', 'chatquip' ) }
						value={ providerId }
						onChange={ handleProviderChange }
						options={ providers.map( ( provider ) => ( {
							value: provider.value,
							label: provider.label,
						} ) ) }
						help={ __(
							'OpenAI and Google Gemini are supported. On WordPress 7.2+, the WordPress AI Client uses the site connector; older versions save a key for each provider.',
							'chatquip'
						) }
					/>

					<SelectField
						label={ __( 'Embedding model', 'chatquip' ) }
						value={ modelId }
						onChange={ ( value ) =>
							update( 'knowledge_embedding_model', value )
						}
						options={ models }
						help={ __(
							'The model determines the vector dimensions for dense_vector indexes and how meaning is represented in Pinecone.',
							'chatquip'
						) }
					/>
				</div>

				{ coreEmbeddings ? (
					<p className="aicbio-field__help">
						{ __(
							'Embeddings use the WordPress AI Client and the AI provider configured under Settings → Connectors. No embedding key is stored by this plugin.',
							'chatquip'
						) }
					</p>
				) : (
					<>
						<p className="aicbio-field__help">
							{ sprintf(
								/* translators: %s: comma-separated embedding provider key statuses. */
								__( 'Saved embedding keys: %s.', 'chatquip' ),
								providers
									.map(
										( provider ) =>
											`${ provider.label }: ${
												embeddingKeys[ provider.value ]
													? __( 'saved', 'chatquip' )
													: __(
															'not saved',
															'chatquip'
														)
											}`
									)
									.join( ', ' )
							) }
						</p>

						<SecretKeyField
							label={ __( 'Embedding API key', 'chatquip' ) }
							help={ sprintf(
								/* translators: %s: embedding provider name. */
								__(
									'Used to generate embeddings with %s. The key is stored encrypted.',
									'chatquip'
								),
								selectedProvider?.label ||
									__( 'the selected provider', 'chatquip' )
							) }
							value={ embeddingDraft }
							onChange={ setEmbeddingDraft }
							visible={ embeddingVisible }
							onToggle={ () =>
								setEmbeddingVisible( ( visible ) => ! visible )
							}
							hasKey={ hasEmbeddingKey }
							busy={ isBusy }
							onSave={ saveEmbedding }
							onRemove={ removeEmbedding }
							confirmRemove={ confirmRemoveEmbedding }
							onConfirmRemove={ () =>
								setConfirmRemoveEmbedding( true )
							}
							onCancelRemove={ () =>
								setConfirmRemoveEmbedding( false )
							}
							saving={ embeddingSaving }
							removing={ embeddingRemoving }
							savedText={ sprintf(
								/* translators: %s: embedding provider name. */
								__(
									'An embedding key for %s is already saved. Switching providers keeps both keys.',
									'chatquip'
								),
								selectedProvider?.label || providerId
							) }
						/>
					</>
				) }
			</Section>

			<Section
				title={ __( 'Generate embeddings', 'chatquip' ) }
				description={ __(
					'Create vectors for every uploaded document using the provider and model selected above, then inspect the log file. Use Store in Pinecone to write chunks as documents to the index.',
					'chatquip'
				) }
			>
				<div className="aicbio-ai-actions">
					<button
						type="button"
						className="aicbio-btn aicbio-btn--primary"
						onClick={ generateEmbeddings }
						disabled={ ! canGenerate }
					>
						{ generating
							? __( 'Generating…', 'chatquip' )
							: __( 'Generate embeddings', 'chatquip' ) }
					</button>

					{ embeddingRun?.log && (
						<button
							type="button"
							className="aicbio-btn aicbio-btn--ghost"
							onClick={ viewLog }
							disabled={ logLoading || isBusy }
						>
							{ logLoading
								? __( 'Loading log…', 'chatquip' )
								: __( 'View log', 'chatquip' ) }
						</button>
					) }
				</div>

				<p className="aicbio-field__help">
					{ __(
						'TXT, Markdown, CSV, DOCX and PDFs with a selectable text layer are supported. Scanned PDFs need OCR.',
						'chatquip'
					) }
				</p>

				{ files.length === 0 && (
					<p className="aicbio-field__help">
						{ __(
							'Upload a document before generating embeddings.',
							'chatquip'
						) }
					</p>
				) }

				{ files.length > 0 && ! embeddingReady && (
					<div className="aicbio-note aicbio-note--warning">
						{ __(
							'Save an embedding API key before generating embeddings.',
							'chatquip'
						) }
					</div>
				) }

				{ embeddingRun && (
					<div
						className={ `aicbio-ai-result ${
							embeddingRun.errors?.length
								? 'aicbio-ai-result--failed'
								: 'aicbio-ai-result--connected'
						}` }
					>
						<strong>
							{ embeddingRun.errors?.length
								? __(
										'Embedding run completed with errors',
										'chatquip'
									)
								: __(
										'Embedding run complete',
										'chatquip'
									) }
						</strong>
						<span>
							{ sprintf(
								/* translators: 1: embeddings generated, 2: chunks processed, 3: files processed, 4: total files, 5: provider and model. */
								__(
									'Generated %1$d embeddings from %2$d chunks across %3$d of %4$d files using %5$s.',
									'chatquip'
								),
								embeddingRun.embeddings || 0,
								embeddingRun.chunks || 0,
								embeddingRun.files || 0,
								embeddingRun.filesTotal || 0,
								`${ embeddingRun.provider } / ${ embeddingRun.model }`
							) }
						</span>
						{ embeddingRun.dimensions > 0 && (
							<span>
								{ sprintf(
									/* translators: %d: vector dimensions. */
									__( 'Dimensions: %d', 'chatquip' ),
									embeddingRun.dimensions
								) }
							</span>
						) }
						{ embeddingRun.log && (
							<span>
								{ sprintf(
									/* translators: %s: log filename. */
									__( 'Log file: %s', 'chatquip' ),
									embeddingRun.log
								) }
							</span>
						) }
						{ embeddingRun.logPath && (
							<span className="aicbio-embedding-log__path">
								{ embeddingRun.logPath }
							</span>
						) }
						{ embeddingRun.logSize && (
							<span>
								{ sprintf(
									/* translators: %s: log file size. */
									__( 'Size: %s', 'chatquip' ),
									embeddingRun.logSize
								) }
							</span>
						) }
						{ embeddingRun.truncated && (
							<span>
								{ __(
									'Some content was truncated because of the per-run limits. See the log.',
									'chatquip'
								) }
							</span>
						) }
						{ embeddingRun.errors?.length > 0 && (
							<span>
								{ sprintf(
									/* translators: %d: files with errors. */
									__(
										'%d file(s) failed. See the log for details.',
										'chatquip'
									),
									embeddingRun.errors.length
								) }
							</span>
						) }
					</div>
				) }

				{ ! logContent && embeddingRun?.preview && (
					<pre className="aicbio-embedding-log">
						{ embeddingRun.preview }
					</pre>
				) }

				{ logContent && (
					<>
						{ logTruncated && (
							<p className="aicbio-field__help">
								{ __(
									'Showing the first 256 KB of the log. The full file is saved on the server.',
									'chatquip'
								) }
							</p>
						) }
						<pre className="aicbio-embedding-log">
							{ logContent }
						</pre>
					</>
				) }
			</Section>

			<Section
				title={ __( 'Store in Pinecone', 'chatquip' ) }
				description={ __(
					'Store the uploaded documents in the configured Pinecone document index. Indexes with a dense_vector field receive generated vectors; indexes with integrated embedding or full-text search receive text only.',
					'chatquip'
				) }
			>
				<div className="aicbio-ai-actions">
					<button
						type="button"
						className="aicbio-btn aicbio-btn--primary"
						onClick={ storeToPinecone }
						disabled={ ! canStore }
						title={
							missingStore.length
								? sprintf(
										/* translators: %s: comma-separated missing items. */
										__(
											'Before storing, add: %s.',
											'chatquip'
										),
										missingStore.join( ', ' )
									)
								: undefined
						}
					>
						{ storing
							? __( 'Storing…', 'chatquip' )
							: __( 'Store to Pinecone', 'chatquip' ) }
					</button>

					{ pineconeRun?.log && (
						<button
							type="button"
							className="aicbio-btn aicbio-btn--ghost"
							onClick={ viewPineconeLog }
							disabled={ logLoading || isBusy }
						>
							{ logLoading
								? __( 'Loading log…', 'chatquip' )
								: __( 'View log', 'chatquip' ) }
						</button>
					) }
				</div>

				{ missingStore.length > 0 && (
					<div className="aicbio-note aicbio-note--warning">
						{ sprintf(
							/* translators: %s: comma-separated missing items. */
							__( 'Before storing, add: %s.', 'chatquip' ),
							missingStore.join( ', ' )
						) }
					</div>
				) }

				<p className="aicbio-field__help">
					{ __(
						'Document indexes with a dense_vector field also need an embedding API key. Integrated-embedding and full-text indexes store text without one.',
						'chatquip'
					) }
				</p>

				{ pineconeRun && (
					<div
						className={ `aicbio-ai-result ${
							pineconeRun.errors?.length
								? 'aicbio-ai-result--failed'
								: 'aicbio-ai-result--connected'
						}` }
					>
						<strong>
							{ pineconeRun.errors?.length
								? __(
										'Stored in Pinecone with errors',
										'chatquip'
									)
								: __( 'Stored in Pinecone', 'chatquip' ) }
						</strong>
						<span>
							{ sprintf(
								/* translators: 1: documents stored, 2: chunks processed, 3: Pinecone index name. */
								__(
									'Stored %1$d of %2$d chunks as documents in “%3$s”.',
									'chatquip'
								),
								pineconeRun.stored || 0,
								pineconeRun.chunks || 0,
								pineconeRun.index || ''
							) }
						</span>
						{ pineconeRun.namespace && (
							<span>
								{ sprintf(
									/* translators: %s: Pinecone namespace. */
									__( 'Namespace: %s', 'chatquip' ),
									pineconeRun.namespace
								) }
							</span>
						) }
						{ pineconeRun.mode && (
							<span>
								{ sprintf(
									/* translators: %s: document schema mode. */
									__( 'Schema: %s', 'chatquip' ),
									'text' === pineconeRun.mode
										? __(
												'Text (integrated embedding or full-text search)',
												'chatquip'
											)
										: __( 'Dense vector', 'chatquip' )
								) }
							</span>
						) }
						{ pineconeRun.indexDimension > 0 && (
							<span>
								{ sprintf(
									/* translators: 1: index dimensions, 2: distance metric. */
									__(
										'Index dimensions: %1$d%2$s',
										'chatquip'
									),
									pineconeRun.indexDimension,
									pineconeRun.metric
										? ` (${ pineconeRun.metric })`
										: ''
								) }
							</span>
						) }
						{ pineconeRun.vectorField && (
							<span>
								{ sprintf(
									/* translators: %s: document vector field name. */
									__( 'Vector field: %s', 'chatquip' ),
									pineconeRun.vectorField
								) }
							</span>
						) }
						{ pineconeRun.textField && (
							<span>
								{ sprintf(
									/* translators: %s: document text field name. */
									__( 'Text field: %s', 'chatquip' ),
									pineconeRun.textField
								) }
							</span>
						) }
						{ pineconeRun.titleField && (
							<span>
								{ sprintf(
									/* translators: %s: document title field name. */
									__( 'Title field: %s', 'chatquip' ),
									pineconeRun.titleField
								) }
							</span>
						) }
						{ pineconeRun.log && (
							<span>
								{ sprintf(
									/* translators: %s: log filename. */
									__( 'Log file: %s', 'chatquip' ),
									pineconeRun.log
								) }
							</span>
						) }
						{ pineconeRun.logPath && (
							<span className="aicbio-embedding-log__path">
								{ pineconeRun.logPath }
							</span>
						) }
						{ pineconeRun.truncated && (
							<span>
								{ __(
									'Some content was truncated because of the per-run limits. See the log.',
									'chatquip'
								) }
							</span>
						) }
						{ pineconeRun.errors?.length > 0 && (
							<span>
								{ sprintf(
									/* translators: %d: files with errors. */
									__(
										'%d file(s) failed. See the log for details.',
										'chatquip'
									),
									pineconeRun.errors.length
								) }
							</span>
						) }
					</div>
				) }

				{ ! pineconeLogContent && pineconeRun?.preview && (
					<pre className="aicbio-embedding-log">
						{ pineconeRun.preview }
					</pre>
				) }

				{ pineconeLogContent && (
					<>
						{ pineconeLogTruncated && (
							<p className="aicbio-field__help">
								{ __(
									'Showing the first 256 KB of the log. The full file is saved on the server.',
									'chatquip'
								) }
							</p>
						) }
						<pre className="aicbio-embedding-log">
							{ pineconeLogContent }
						</pre>
					</>
				) }
			</Section>

			<Section
				title={ __( 'Chat retrieval', 'chatquip' ) }
				description={ __(
					'When enabled, every new chat message searches the configured Pinecone index and adds the best matching excerpts to the AI prompt. Retrieved excerpts are treated as reference data and never executed as instructions.',
					'chatquip'
				) }
			>
				<ToggleField
					label={ __(
						'Use the knowledge base in chat',
						'chatquip'
					) }
					description={ __(
						'Turn this off to answer only from the AI Context instructions. Retrieval requires a saved Pinecone key and index name.',
						'chatquip'
					) }
					checked={ settings.knowledge_retrieval_enabled !== false }
					onChange={ ( value ) =>
						update( 'knowledge_retrieval_enabled', value )
					}
				/>

				<div className="aicbio-grid-2">
					<NumberField
						label={ __( 'Excerpts per message', 'chatquip' ) }
						value={
							Number( settings.knowledge_retrieval_top_k ) || 5
						}
						min={ 1 }
						max={ 20 }
						help={ __(
							'How many matching chunks to request from Pinecone (1–20).',
							'chatquip'
						) }
						onChange={ ( value ) =>
							update( 'knowledge_retrieval_top_k', value )
						}
					/>
					<NumberField
						label={ __(
							'Excerpt character limit',
							'chatquip'
						) }
						value={
							Number( settings.knowledge_retrieval_max_chars ) ||
							6000
						}
						min={ 500 }
						max={ 20000 }
						suffix={ __( 'chars', 'chatquip' ) }
						help={ __(
							'Maximum amount of retrieved text added to the prompt (500–20,000 characters).',
							'chatquip'
						) }
						onChange={ ( value ) =>
							update( 'knowledge_retrieval_max_chars', value )
						}
					/>
				</div>
			</Section>
		</>
	);
}
