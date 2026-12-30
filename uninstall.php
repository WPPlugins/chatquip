<?php
/**
 * Uninstall cleanup.
 *
 * @package AICBIO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'aicbio_settings' );
delete_option( 'aicbio_ai_status' );
delete_option( 'aicbio_ai_context' );
delete_option( 'aicbio_knowledge_files' );
delete_option( 'aicbio_knowledge_logs' );

foreach ( array( 'gemini', 'claude', 'openai', 'deepseek', 'pinecone', 'embedding_openai', 'embedding_gemini' ) as $aicbio_provider ) {
	delete_option( 'aicbio_api_key_' . $aicbio_provider );
}

unset( $aicbio_provider );

global $wpdb;

$transient_like       = $wpdb->esc_like( '_transient_aicbio_rate_' ) . '%';
$timeout_like         = $wpdb->esc_like( '_transient_timeout_aicbio_rate_' ) . '%';
$context_like         = $wpdb->esc_like( '_transient_aicbio_pinecone_ctx_' ) . '%';
$context_timeout_like = $wpdb->esc_like( '_transient_timeout_aicbio_pinecone_ctx_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$transient_like,
		$timeout_like,
		$context_like,
		$context_timeout_like
	)
);

$blob_like = $wpdb->esc_like( 'aicbio_knowledge_blob_' ) . '%';
$log_like  = $wpdb->esc_like( 'aicbio_knowledge_log_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$blob_like,
		$log_like
	)
);

$aicbio_uploads       = wp_upload_dir();
$aicbio_knowledge_dir = trailingslashit( (string) $aicbio_uploads['basedir'] ) . 'chatquip-knowledge';

if ( is_dir( $aicbio_knowledge_dir ) ) {
	$aicbio_files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $aicbio_knowledge_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $aicbio_files as $aicbio_file ) {
		if ( $aicbio_file->isLink() || $aicbio_file->isFile() ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $aicbio_file->getPathname() );
		} elseif ( $aicbio_file->isDir() ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			@rmdir( $aicbio_file->getPathname() );
		}
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	@rmdir( $aicbio_knowledge_dir );
}
