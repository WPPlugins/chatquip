/**
 * Admin application shell.
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Toast from './components/toast';
import useUnsavedChangesWarning from './hooks/use-unsaved-changes-warning';
import LivePreview from './preview/live-preview';
import useAiContext from './store/use-ai-context';
import useAiProvider from './store/use-ai-provider';
import useKnowledge from './store/use-knowledge';
import useSettings from './store/use-settings';
import AdvancedTab from './tabs/advanced-tab';
import AiContextTab from './tabs/ai-context-tab';
import AiProviderTab from './tabs/ai-provider-tab';
import AppearanceTab from './tabs/appearance-tab';
import AvatarsTab from './tabs/avatars-tab';
import GeneralTab from './tabs/general-tab';
import KnowledgeTab from './tabs/knowledge-tab';

const TABS = [
	{ id: 'general', label: __( 'General', 'chatquip' ) },
	{ id: 'ai-context', label: __( 'AI Context', 'chatquip' ) },
	{ id: 'ai-provider', label: __( 'AI Provider', 'chatquip' ) },
	{ id: 'knowledge', label: __( 'Knowledge', 'chatquip' ) },
	{ id: 'appearance', label: __( 'Appearance', 'chatquip' ) },
	{ id: 'avatars', label: __( 'Avatars', 'chatquip' ) },
	{ id: 'advanced', label: __( 'Advanced', 'chatquip' ) },
];

function SaveControls( {
	statusLabel,
	statusModifier,
	dirty,
	isSaving,
	save,
} ) {
	return (
		<>
			<span
				className={ `aicbio-status aicbio-status--${ statusModifier }` }
				role="status"
				aria-live="polite"
			>
				<span className="aicbio-status__dot" aria-hidden="true" />
				{ statusLabel }
			</span>
			<button
				type="button"
				className="aicbio-btn aicbio-btn--primary"
				onClick={ save }
				disabled={ ! dirty || isSaving }
			>
				{ isSaving
					? __( 'Saving…', 'chatquip' )
					: __( 'Save changes', 'chatquip' ) }
			</button>
		</>
	);
}

function SettingsApp( { config } ) {
	const [ activeTab, setActiveTab ] = useState( 'general' );
	const {
		settings,
		dirty,
		status,
		toast,
		update,
		updateColor,
		applyProvider,
		notify,
		save,
		dismissToast,
	} = useSettings( config );
	const {
		ai,
		busy: aiBusy,
		selectProvider,
		saveKey,
		removeKey,
		testConnection,
	} = useAiProvider( config, applyProvider, notify );
	const aiContext = useAiContext( config, notify );
	const {
		knowledge,
		busy: knowledgeBusy,
		saveKey: saveKnowledgeKey,
		removeKey: removeKnowledgeKey,
		uploadFiles: uploadKnowledgeFiles,
		deleteFile: deleteKnowledgeFile,
		generateEmbeddings: generateKnowledgeEmbeddings,
		readLog: readKnowledgeLog,
		storeToPinecone: storeKnowledgeToPinecone,
	} = useKnowledge( config, notify );

	const isSaving = status === 'saving';
	const hasUnsavedChanges = dirty || aiContext.dirty;

	useUnsavedChangesWarning( hasUnsavedChanges );

	let statusLabel = __( 'All changes saved', 'chatquip' );
	let statusModifier = 'clean';

	if ( isSaving ) {
		statusLabel = __( 'Saving…', 'chatquip' );
		statusModifier = 'saving';
	} else if ( status === 'error' ) {
		statusLabel = __( 'Save failed', 'chatquip' );
		statusModifier = 'error';
	} else if ( dirty ) {
		statusLabel = __( 'Unsaved changes', 'chatquip' );
		statusModifier = 'dirty';
	} else if ( status === 'saved' ) {
		statusLabel = __( 'Saved', 'chatquip' );
	}

	return (
		<div className="aicbio-admin">
			<header className="aicbio-admin__header">
				<div className="aicbio-admin__heading">
					<h1>
						{ __(
							'ChatQuip – AI Website Assistant',
							'chatquip'
						) }
					</h1>
					<p>
						{ __(
							'Customize the chatbot that greets visitors on your site.',
							'chatquip'
						) }
					</p>
				</div>

				<div className="aicbio-admin__actions aicbio-admin__actions--header">
					<SaveControls
						statusLabel={ statusLabel }
						statusModifier={ statusModifier }
						dirty={ dirty }
						isSaving={ isSaving }
						save={ save }
					/>
				</div>
			</header>

			<div className="aicbio-admin__layout">
				<main className="aicbio-admin__main">
					<div
						className="aicbio-tabs"
						role="tablist"
						aria-label={ __(
							'Chatbot settings',
							'chatquip'
						) }
					>
						{ TABS.map( ( tab ) => (
							<button
								key={ tab.id }
								type="button"
								role="tab"
								id={ `aicbio-tab-${ tab.id }` }
								aria-selected={ activeTab === tab.id }
								aria-controls="aicbio-tab-panel"
								className={ `aicbio-tabs__tab${
									activeTab === tab.id ? ' is-active' : ''
								}` }
								onClick={ () => setActiveTab( tab.id ) }
							>
								{ tab.label }
							</button>
						) ) }
					</div>

					<div
						id="aicbio-tab-panel"
						className="aicbio-card"
						role="tabpanel"
						aria-labelledby={ `aicbio-tab-${ activeTab }` }
						tabIndex={ -1 }
					>
						{ activeTab === 'general' && (
							<GeneralTab
								settings={ settings }
								update={ update }
							/>
						) }
						{ activeTab === 'ai-context' && (
							<AiContextTab aiContext={ aiContext } />
						) }
						{ activeTab === 'ai-provider' && (
							<AiProviderTab
								ai={ ai }
								busy={ aiBusy }
								onSelect={ selectProvider }
								onSaveKey={ saveKey }
								onTest={ testConnection }
								onRemoveKey={ removeKey }
							/>
						) }
						{ activeTab === 'knowledge' && (
							<KnowledgeTab
								settings={ settings }
								update={ update }
								knowledge={ knowledge }
								busy={ knowledgeBusy }
								onSaveKey={ saveKnowledgeKey }
								onRemoveKey={ removeKnowledgeKey }
								onUploadFiles={ uploadKnowledgeFiles }
								onDeleteFile={ deleteKnowledgeFile }
								onGenerateEmbeddings={
									generateKnowledgeEmbeddings
								}
								onReadLog={ readKnowledgeLog }
								onStoreToPinecone={ storeKnowledgeToPinecone }
							/>
						) }
						{ activeTab === 'appearance' && (
							<AppearanceTab
								settings={ settings }
								update={ update }
								updateColor={ updateColor }
							/>
						) }
						{ activeTab === 'avatars' && (
							<AvatarsTab
								settings={ settings }
								update={ update }
							/>
						) }
						{ activeTab === 'advanced' && (
							<AdvancedTab
								settings={ settings }
								update={ update }
								aiLabel={ ai.activeLabel }
								onManageProviders={ () =>
									setActiveTab( 'ai-provider' )
								}
							/>
						) }
					</div>

					<p className="aicbio-admin__footer">
						{ __(
							'Settings are stored with the WordPress options API.',
							'chatquip'
						) }
					</p>
				</main>

				<aside
					className="aicbio-admin__aside"
					aria-label={ __( 'Preview', 'chatquip' ) }
				>
					<div className="aicbio-admin__actions aicbio-admin__actions--aside">
						<SaveControls
							statusLabel={ statusLabel }
							statusModifier={ statusModifier }
							dirty={ dirty }
							isSaving={ isSaving }
							save={ save }
						/>
					</div>
					<LivePreview settings={ settings } />
					<div
						className="aicbio-admin__aside-warning"
						hidden={ !! settings.enabled }
					>
						{ __(
							'The chatbot is currently disabled.',
							'chatquip'
						) }
					</div>
				</aside>
			</div>

			{ toast && <Toast toast={ toast } onDismiss={ dismissToast } /> }
		</div>
	);
}

export default function App( { config } ) {
	if ( ! config?.settings ) {
		return (
			<div className="aicbio-admin">
				<div className="aicbio-card">
					<p>
						{ __(
							'The settings application could not load. Run npm run build in the plugin directory and reload this page.',
							'chatquip'
						) }
					</p>
				</div>
			</div>
		);
	}

	return <SettingsApp config={ config } />;
}
