<?php
/**
 * Managing installation and remotion of muplugin
 *
 * Class used to copy and delete mu-plugin
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

use NUNIL\Nunil_Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with methods used to install and uninstall muplugin
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Manage_Muplugin {

	/**
	 * Checks if nunil mu-plugin is installed.
	 *
	 * @since 1.0.0
	 * @return bool Returns true if the mu-plugin is in the mu-plugin dir; false otherwise.
	 */
	public static function is_nunil_muplugin_installed() {
		$mu_dir    = ( defined( 'WPMU_PLUGIN_DIR' ) && defined( 'WPMU_PLUGIN_URL' ) ) ? WPMU_PLUGIN_DIR : trailingslashit( WP_CONTENT_DIR ) . 'mu-plugins';
		$mu_dir    = untrailingslashit( $mu_dir );
		$mu_plugin = $mu_dir . '/no-unsafe-inline-output-buffering.php';
		return file_exists( $mu_plugin );
	}

	/**
	 * Checks if the installed mu-plugin differs from the one of the plugin
	 *
	 * The mu-plugin is copied again on update (nunil_upgrade), when the version changes:
	 * a development version, or files copied by hand, can leave an older mu-plugin.
	 *
	 * @since 1.4.0
	 * @return bool True if the mu-plugin is installed and differs from the one of the plugin.
	 */
	public static function is_nunil_muplugin_outdated() {
		if ( ! self::is_nunil_muplugin_installed() ) {
			return false;
		}
		$mu_dir = ( defined( 'WPMU_PLUGIN_DIR' ) && defined( 'WPMU_PLUGIN_URL' ) ) ? WPMU_PLUGIN_DIR : trailingslashit( WP_CONTENT_DIR ) . 'mu-plugins';
		$source = NO_UNSAFE_INLINE_PLUGIN_DIR . '/mu-plugin/no-unsafe-inline-output-buffering.php';
		$dest   = untrailingslashit( $mu_dir ) . '/no-unsafe-inline-output-buffering.php';
		if ( ! is_readable( $source ) || ! is_readable( $dest ) ) {
			return false;
		}
		return md5_file( $source ) !== md5_file( $dest );
	}

	/**
	 * Toggles muplugin installation.
	 *
	 * @since 1.0.0
	 * @return void
	 * @throws \NUNIL\Nunil_Exception Error managing mu-plugin.
	 */
	public static function toggle_nunil_muplugin_installation() {
		$mu_dir = ( defined( 'WPMU_PLUGIN_DIR' ) && defined( 'WPMU_PLUGIN_URL' ) ) ? WPMU_PLUGIN_DIR : trailingslashit( WP_CONTENT_DIR ) . 'mu-plugins';
		$mu_dir = untrailingslashit( $mu_dir );
		$source = NO_UNSAFE_INLINE_PLUGIN_DIR . '/mu-plugin/no-unsafe-inline-output-buffering.php';
		$dest   = $mu_dir . '/no-unsafe-inline-output-buffering.php';

		if ( ! self::is_nunil_muplugin_installed() ) {
			// INSTALL.
			if ( ! wp_mkdir_p( $mu_dir ) ) {
				$error = sprintf(
					// translators: %s is the path to mu-plugin dir.
					__( 'Error in plugin activation! The following directory could not be created: %s.', 'no-unsafe-inline' ),
					$mu_dir
				);
				throw new Nunil_Exception( esc_html( $error ), 3001, 3 );
			}
			if ( ! copy( $source, $dest ) ) {
				// translators: %1$s is the source directory;  %2$s is the dest directory.
				$error = sprintf( __( 'Error in plugin activation! Could not copy the No unsafe-inline\'s mu-plugin from %1$s to %2$s.', 'no-unsafe-inline' ), $source, $dest );
				throw new Nunil_Exception( esc_html( $error ), 3002, 3 );
			}
		} elseif ( file_exists( $dest ) && ! unlink( $dest ) ) {
			// translators: %s is the path to mu-plugin dir.
			$error = sprintf( __( 'Error in plugin deactivation! Could not remove the No unsafe-inline\'s mu-plugin from %s.', 'no-unsafe-inline' ), $dest );
			throw new Nunil_Exception( esc_html( $error ), 3003, 3 );
		}
	}
}
