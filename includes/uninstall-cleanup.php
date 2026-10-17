<?php
/**
 * Uninstall cleanup for Factorial2000 Translator.
 *
 * Removes plugin options, transients, user meta and the per-post language
 * list and Prom.ua keywords. Post content ([:xx] blocks) is user data and stays untouched.
 * Loaded only from uninstall.php.
 *
 * @package Factorial2000_Translator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete everything the plugin stored.
 *
 * @return void
 */
function f2000tr_uninstall_cleanup() {
	global $wpdb;

	// Every f2000tr_* option.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off listing on uninstall.
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'f2000tr_' ) . '%' ) );

	$known = array(
		'f2000tr_site_languages',
		'f2000tr_main_language',
		'f2000tr_prefix_main_language',
		'f2000tr_detect_browser_language',
		'f2000tr_post_types',
	);

	foreach ( array_unique( array_merge( $known, (array) $names ) ) as $name ) {
		delete_option( $name );
	}

	delete_transient( 'f2000tr_activated' );

	delete_metadata( 'user', 0, 'f2000tr_content_lang', '', true );
	delete_metadata( 'post', 0, '_f2000tr_languages', '', true );
	delete_metadata( 'post', 0, '_f2000tr_prom_keywords', '', true );
}
