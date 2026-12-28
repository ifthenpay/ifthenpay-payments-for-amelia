<?php
/**
 * Uninstall routine: removes plugin options and the transactions table.
 *
 * @package Ifthenpay\Amelia
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$iftp_am_options = array(
	'iftp_am_activated',
	'iftp_am_db_version',
	'iftp_am_settings',
	'iftp_am_callback_status',
	'iftp_am_method_catalog',
);

wp_clear_scheduled_hook( 'iftp_am_sweep' );

foreach ( $iftp_am_options as $iftp_am_option ) {
	delete_option( $iftp_am_option );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall-time drop of a plugin-owned table; no caching layer applies.
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ifthenpay_am_transactions' );
