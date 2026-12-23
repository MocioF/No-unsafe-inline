<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * When populating this file, consider the following flow
 * of control:
 *
 * - This method should be static
 * - Check if the $_REQUEST content actually is the plugin name
 * - Run an admin referrer check to make sure it goes through authentication
 * - Verify the output of $_GET makes sense
 * - Repeat with other user roles. Best directly by using the links/query string parameters.
 * - Repeat things for multisite. Once for a single site in the network, once sitewide.
 *
 * This file may be updated more in future version of the Boilerplate; however, this is the
 * general skeleton and outline for how the file should work.
 *
 * For more information, see the following discussion:
 * https://github.com/tommcfarlin/WordPress-Plugin-Boilerplate/pull/123#issuecomment-28541913
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 *
 * @package    No_Unsafe_Inline
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// The plugin is not loaded during the uninstall: only the class with the cleanup, which needs WordPress only.
require_once __DIR__ . '/includes/class-no-unsafe-inline-deactivator.php';

// If we are in multisite we delete for all blogs (deletion = network level).
if ( is_multisite() ) {

	// Get all blogs in the network and delete tables on each one.
	$no_unsafe_inline_blog_ids = $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs" );

	foreach ( $no_unsafe_inline_blog_ids as $no_unsafe_inline_site_id ) {
		switch_to_blog( $no_unsafe_inline_site_id );

		no_unsafe_inline_uninstall_plugin();

		restore_current_blog();
	}
	no_unsafe_inline_mu_plugin_delete();
} else {
	no_unsafe_inline_uninstall_plugin();
	no_unsafe_inline_mu_plugin_delete();
}

/**
 * Remove all options, transients, tables and models of the current site on uninstall
 *
 * The same code as the deactivation with "remove tables" and "remove options" (until 1.3.x
 * only the options no-unsafe-inline_* were removed and the logs table was left).
 *
 * @since 1.0.0
 * @return void
 */
function no_unsafe_inline_uninstall_plugin() {
	\NUNIL\includes\No_Unsafe_Inline_Deactivator::remove_site_options();
	\NUNIL\includes\No_Unsafe_Inline_Deactivator::remove_site_tables();
}

/**
 * Remove the mu-plugin on uninstall
 *
 * @since 1.0.0
 * @return void
 */
function no_unsafe_inline_mu_plugin_delete() {
	$mu_dir    = ( defined( 'WPMU_PLUGIN_DIR' ) && defined( 'WPMU_PLUGIN_URL' ) ) ? WPMU_PLUGIN_DIR : trailingslashit( WP_CONTENT_DIR ) . 'mu-plugins';
	$mu_dir    = untrailingslashit( $mu_dir );
	$mu_plugin = $mu_dir . '/no-unsafe-inline-output-buffering.php';
	if ( file_exists( $mu_plugin ) ) {
		unlink( $mu_plugin );
	}
}
