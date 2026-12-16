<?php
/**
 * Runs when the plugin is deleted from WordPress.
 * Data is only removed if "Delete all data on uninstall" is ticked in Settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$sal_settings = get_option( 'sal_settings', array() );

wp_clear_scheduled_hook( 'sal_daily_cleanup' );

if ( empty( $sal_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$sal_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'sal_link' ) ); // phpcs:ignore WordPress.DB
foreach ( $sal_ids as $sal_id ) {
	wp_delete_post( (int) $sal_id, true );
}

$sal_terms = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'sal_link_category' ) ); // phpcs:ignore WordPress.DB
foreach ( $sal_terms as $sal_term ) {
	$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $sal_term->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB
	$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $sal_term->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB
	$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $sal_term->term_id ) ); // phpcs:ignore WordPress.DB
	$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $sal_term->term_id ) ); // phpcs:ignore WordPress.DB
}

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sal_clicks" ); // phpcs:ignore WordPress.DB

delete_option( 'sal_settings' );
delete_option( 'sal_db_version' );
delete_option( 'sal_flush_rewrite' );
flush_rewrite_rules();
