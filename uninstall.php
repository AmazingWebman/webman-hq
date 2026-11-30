<?php
/**
 * Runs when the plugin is deleted (not deactivated). Data is kept unless
 * WHQ_DELETE_DATA is defined as true in wp-config.php, so client history
 * is never lost by accident.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
if ( ! defined( 'WHQ_DELETE_DATA' ) || true !== WHQ_DELETE_DATA ) {
	return;
}
global $wpdb;
foreach ( array( 'clients', 'sites', 'requests', 'messages', 'files', 'activity', 'tokens' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}whq_{$t}" ); // phpcs:ignore WordPress.DB
}
delete_option( 'whq_settings' );
delete_option( 'whq_db_version' );
remove_role( 'hq_client' );
