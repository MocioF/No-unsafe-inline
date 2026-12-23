<?php
/**
 * Fired during plugin deactivation
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/includes
 */

namespace NUNIL\includes;

use NUNIL\Nunil_Manage_Muplugin;
use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Exception;

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.0.0
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/includes
 * @author     Giuseppe Foti <foti.giuseppe@gmail.com>
 */
class No_Unsafe_Inline_Deactivator {

	/**
	 * Fired during plugin deactivation.
	 *
	 * On plugin complete deactivation we uninstall the mu-plugin (and we don't delete the db tables).
	 *
	 * @param bool $network_wide Indicates if the plugin is network activated.
	 * @since    1.0.0
	 * @return   void
	 */
	public static function deactivate( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			if ( function_exists( 'get_sites' ) && class_exists( 'WP_Site_Query' ) ) {
				// All the sites: get_sites() returns at most 100 sites by default.
				$args  = array(
					'orderby' => 'id',
					'order'   => 'asc',
					'number'  => 0,
					'fields'  => 'ids',
				);
				$sites = get_sites( $args );
			}
			if ( ! empty( $sites ) ) {
				$remove_mu_plugin = true;
				foreach ( $sites as $site_id ) {
					switch_to_blog( intval( $site_id ) );
					// We don't remove mu-plugin if plugin is local activated.
					if ( in_array( NO_UNSAFE_INLINE_PLUGIN_BASENAME, (array) get_option( 'active_plugins', array() ), true ) ) {
						$remove_mu_plugin = false;
					} else {
						// The tables and settings of the site, if set in its options (ignored until 1.3.x).
						self::remove_site_data_if_set();
					}
					Log::info( esc_html__( 'Deactivated plugin.', 'no-unsafe-inline' ) );
					restore_current_blog();
				}
				// On network wide deactivation, remove mu-plugin.
				if ( true === $remove_mu_plugin && Nunil_Manage_Muplugin::is_nunil_muplugin_installed() ) {
					try {
						Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
					} catch ( Nunil_Exception $ex ) {
						$ex->logexception();
					}
				}
			} else {
				Log::error( esc_html__( 'Impossible to perform network deactivation on older wp installation with more than 10000 sites', 'no-unsafe-inline' ) );
			}
		} else {
			// On single site deactivation, remove tables and settings, if set in options.
			self::remove_site_data_if_set();
			// Remove mu-plugin only if is not a multisite enviroment.
			if ( false === is_multisite() && Nunil_Manage_Muplugin::is_nunil_muplugin_installed() ) {
				try {
					Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
				} catch ( Nunil_Exception $ex ) {
					$ex->logexception();
				}
			}
		}
	}

	/**
	 * Run when a blog is removed from network
	 *
	 * @since 1.0.0
	 * @param \WP_Site $params Site object.
	 * @return void
	 */
	public static function remove_blog( $params ) {
		switch_to_blog( intval( $params->blog_id ) );

		DB::remove_data_tables();

		restore_current_blog();
	}

	/**
	 * Removes the tables and the settings of the current site, if set in its options
	 *
	 * Used by the deactivation of a site and, for each site, by the network deactivation
	 * (until 1.3.x the network deactivation ignored remove_tables and remove_options).
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function remove_site_data_if_set(): void {
		$options = get_option( 'no-unsafe-inline' );
		if ( ! is_array( $options ) ) {
			return;
		}
		if ( isset( $options['remove_tables'] ) && 1 === $options['remove_tables'] ) {
			self::remove_site_tables();
		}
		if ( isset( $options['remove_options'] ) && 1 === $options['remove_options'] ) {
			self::remove_site_options();
		}
	}

	/**
	 * Drops the tables of the current site and removes its models
	 *
	 * Self-contained (only $wpdb and WordPress functions): uninstall.php uses it without
	 * loading the plugin. Until 1.3.x uninstall.php dropped {prefix}nunil_nunil_logs instead
	 * of the logs table, and the models trained on the tables were left.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function remove_site_tables(): void {
		global $wpdb;
		foreach ( array( 'inline_scripts', 'external_scripts', 'event_handlers', 'occurences', 'logs' ) as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'nunil_' . $table . '`' ); // phpcs:ignore WordPress.DB
		}
		self::remove_models();
	}

	/**
	 * Removes the options, transients and user settings of the current site
	 *
	 * All the options named no-unsafe-inline, no-unsafe-inline-* and no-unsafe-inline_*, also
	 * the ones not autoloaded (until 1.3.x uninstall.php removed only no-unsafe-inline_*, so the
	 * main options were left, and the deactivation used an incomplete list); the transients
	 * nunil_* and no_unsafe_inline_*; the notices dismissed by the users.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function remove_site_options(): void {
		global $wpdb;
		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT `option_name` FROM ' . $wpdb->options . ' WHERE `option_name` = %s OR `option_name` LIKE %s OR `option_name` LIKE %s',
				'no-unsafe-inline',
				$wpdb->esc_like( 'no-unsafe-inline-' ) . '%',
				$wpdb->esc_like( 'no-unsafe-inline_' ) . '%'
			)
		);
		foreach ( $names as $name ) {
			delete_option( $name );
		}

		$transients = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT `option_name` FROM ' . $wpdb->options . ' WHERE `option_name` LIKE %s OR `option_name` LIKE %s',
				$wpdb->esc_like( '_transient_nunil_' ) . '%',
				$wpdb->esc_like( '_transient_no_unsafe_inline_' ) . '%'
			)
		);
		foreach ( $transients as $transient ) {
			delete_transient( substr( $transient, strlen( '_transient_' ) ) );
		}

		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'nunil_dismissed_notices', '', true );
	}

	/**
	 * Removes the folder of the models of the current site
	 *
	 * The same folder of Nunil_Knn_Trainer::persistent_files_basename(): only the .rbx (and
	 * temporary) files of the plugin, then the folder if empty.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function remove_models(): void {
		$dir  = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'no-unsafe-inline';
		$dirs = array();
		if ( is_multisite() ) {
			$dirs[] = $dir . '/' . strval( get_current_blog_id() );
		}
		$dirs[] = $dir;
		foreach ( $dirs as $folder ) {
			if ( ! is_dir( $folder ) ) {
				continue;
			}
			foreach ( (array) glob( $folder . '/nunil_*.rbx*' ) as $file ) {
				if ( is_string( $file ) && is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
			// Only an empty folder: the main one may have the folders of the other sites.
			if ( is_array( scandir( $folder ) ) && 2 === count( (array) scandir( $folder ) ) ) {
				rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPressVIPMinimum.Functions.RestrictedFunctions.directory_rmdir
			}
		}
	}
}
