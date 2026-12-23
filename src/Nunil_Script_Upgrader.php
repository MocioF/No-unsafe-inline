<?php
/**
 * Upgrade external script and styles when a plugin is upgraded
 *
 * This class is used to upgrade scripts and style in external_scripts table
 * when a plugin or a theme is upgraded
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.1.5
 */

namespace NUNIL;

use Error;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Lib_Utils as Utils;

/**
 * Class with methods used to upgrade external_scripts entries on plugin/theme/wp upgrade
 *
 * @package No_unsafe-inline
 * @since   1.1.5
 */
class Nunil_Script_Upgrader {

	/**
	 * The transient name
	 *
	 * @var string The name of the transient used on wp plugin/themes update.
	 */
	private static $transient_name = 'nunil_upgrading_assets';

	/**
	 * Upgrades external_scripts entries after upgrade.
	 *
	 * This function is hooked on upgrader_process_complete.
	 * The hook is caller when WordPress completes its upgrade process.
	 *
	 * @since 1.1.5
	 * @access public
	 * @param \WP_Upgrader|\Theme_Upgrader|\Plugin_Upgrader                                                              $upgrader_object WP_Upgrader instance.
	 * @param array{'action': string, 'type': string, 'bulk': bool, 'plugins'?: array<string>, 'themes'?: array<string>} $options Array of bulk item update data.
	 * @return void
	 */
	public static function update_external_script_entries( $upgrader_object, $options ): void {
		$transient_value = get_transient( self::$transient_name );
		if ( false === $transient_value ) {
			return;
		}
		if ( 'update' === $options['action'] ) {
			if ( $upgrader_object instanceof \Theme_Upgrader &&
				array_key_exists( 'themes', $options ) &&
				'theme' === $options['type']
				) {
				foreach ( $options['themes'] as $theme ) {
					$info   = $upgrader_object->theme_info( $theme );
					$newver = ( false !== $info ) ? $info->get( 'Version' ) : false;
					if ( is_string( $newver ) && '' !== $newver ) {
						$oldver = self::get_old_asset_version( $options['type'], $theme );
						self::update_wp_asset_scripts( $options['type'], $theme, $oldver, $newver );
					}
				}
			}
			if ( $upgrader_object instanceof \Plugin_Upgrader &&
				array_key_exists( 'plugins', $options ) &&
				'plugin' === $options['type']
				) {
				foreach ( $options['plugins'] as $plugin ) {
					$slug = dirname( $plugin );
					// A single-file plugin has no folder of assets ("." matched every row until 1.3.x).
					if ( '.' === $slug ) {
						continue;
					}
					$data   = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
					$newver = $data['Version'];
					$oldver = self::get_old_asset_version( $options['type'], $slug );
					self::update_wp_asset_scripts( $options['type'], $slug, $oldver, $newver );
				}
			}
			if ( 'core' === $options['type'] ) {
				$newver = self::installed_wp_version();
				$slug   = '';
				$oldver = self::get_old_asset_version( $options['type'], $slug );
				self::update_wp_asset_scripts( $options['type'], $slug, $oldver, $newver );
			}
		}
		delete_transient( self::$transient_name );
	}

	/**
	 * Sets/Updates a transient with data of the upgraded plugin/theme
	 *
	 * This function is hooked on upgrader_pre_install hook.
	 *
	 * @since 1.1.5
	 * @access public
	 * @param  bool|\WP_Error                                                                                                  $response Installation response.
	 * @param array{'plugin'?: string, 'theme'?: string, 'temp_backup'?: array{'slug': string, 'src': string, 'dir': string}} $hook_extra Array of bulk item update data.
	 * @return void
	 */
	public static function set_info_from_upgrader_pre_install( $response, $hook_extra ) {
		if ( is_wp_error( $response ) ) {
			return;
		}

		$transient_value = get_transient( self::$transient_name );

		$type   = '';
		$slug   = '';
		$oldver = '';

		if ( false === $transient_value ) {
			$transient_value = array();
		}
		// The slug from the plugin file and the theme (temp_backup exists only since WordPress 6.3).
		if ( array_key_exists( 'plugin', $hook_extra ) ) {
			$type   = 'plugin';
			$slug   = dirname( $hook_extra['plugin'] );
			$data   = get_plugin_data( WP_PLUGIN_DIR . '/' . $hook_extra['plugin'], false, false );
			$oldver = $data['Version'];
		}

		if ( array_key_exists( 'theme', $hook_extra ) ) {
			$type = 'theme';
			$slug = $hook_extra['theme'];

			$theme  = wp_get_theme( $slug );
			$oldver = $theme->get( 'Version' );
		}

		if ( 'plugin' === $type || 'theme' === $type ) {
			$row = array(
				'type'   => $type,
				'slug'   => $slug,
				'oldver' => $oldver,
			);
			if ( is_array( $transient_value ) ) {
				$transient_value[] = $row;
				set_transient( self::$transient_name, $transient_value, 0 );
			}
		}
	}

	/**
	 * Sets/Updates a transient with data on core upgrade
	 *
	 * This function is hooked on update_feedback hook.
	 *
	 * @since 1.1.5
	 * @access public
	 * @return void
	 */
	public static function set_info_from_core_upgrader(): void {
		global $wp_version;
		$transient_value = get_transient( self::$transient_name );

		if ( ! is_array( $transient_value ) ) {
			$transient_value = array();
		}
		foreach ( $transient_value as $row ) {
			if ( is_array( $row ) && 'core' === $row['type'] ) {
				return;
			}
		}
		$row               = array(
			'type'   => 'core',
			'slug'   => '',
			'oldver' => $wp_version,
		);
		$transient_value[] = $row;
		set_transient( self::$transient_name, $transient_value, 0 );
	}

	/**
	 * Retrieves the old version value from the transient
	 *
	 * @param string $type The type of the wp asset.
	 * @param string $slug The slug of the plugin or theme.
	 * @return string
	 */
	private static function get_old_asset_version( $type, $slug ) {
		$transient_value = get_transient( self::$transient_name );
		if ( is_array( $transient_value ) ) {
			foreach ( $transient_value as $row ) {
				if ( is_array( $row ) &&
					$type === $row['type'] &&
					$slug === $row['slug']
				) {
					return Utils::safe_strval( $row['oldver'] );
				}
			}
		}
		return '';
	}

	/**
	 * The version of WordPress in wp-includes/version.php
	 *
	 * During a core update the global $wp_version is still the version updated from:
	 * update_core() loads the new version.php in a local variable. Until 1.3.x the new version
	 * was read from the global, so the URLs of the core were never updated.
	 *
	 * @since 1.4.0
	 * @return string
	 */
	private static function installed_wp_version() {
		$read = static function () {
			$wp_version = '';
			include ABSPATH . 'wp-includes/version.php';
			return $wp_version;
		};
		return Utils::safe_strval( $read() );
	}

	/**
	 * The URL prefixes of the assets of a plugin, a theme or the core
	 *
	 * @since 1.4.0
	 * @param string $type plugin, theme or core.
	 * @param string $slug The slug of the plugin or theme.
	 * @return array<string>
	 */
	private static function asset_prefixes( $type, $slug ) {
		switch ( $type ) {
			case 'plugin':
				return ( '' !== $slug && '.' !== $slug ) ? array( trailingslashit( plugins_url() ) . $slug . '/' ) : array();
			case 'theme':
				return '' !== $slug ? array( trailingslashit( get_theme_root_uri( $slug ) ) . $slug . '/' ) : array();
			case 'core':
				return array( site_url( '/wp-admin/' ), includes_url() );
			default:
				return array();
		}
	}

	/**
	 * Gets an array of scripts to be upgraded
	 *
	 * @param string $type plugin, theme or core.
	 * @param string $slug The slug of the upgraded plugin or theme.
	 * @return array<object{'ID': string, 'directive': string, 'tagname': string, 'src_attrib': string}>|null
	 */
	private static function get_external_scripts_by_slug( $type, $slug = '' ) {
		$ids = array();
		foreach ( self::asset_prefixes( $type, $slug ) as $prefix ) {
			$rows = DB::get_external_with_prefix( $prefix );
			if ( is_array( $rows ) ) {
				array_push( $ids, ...$rows );
			}
		}
		return 0 < count( $ids ) ? $ids : null;
	}

	/**
	 * Updates the src_attrib of external script and rehashes the new ones.
	 *
	 * @param string $type The type of wp asset (theme or plugin).
	 * @param string $slug The slug.
	 * @param string $oldver The old version of the wp asset.
	 * @param string $newver The new version of the wp_asset.
	 * @return void
	 */
	private static function update_wp_asset_scripts( $type, $slug, $oldver, $newver ) {
		$msg_upd = sprintf(
			// translators: %1$s is the type of wp asset (plugin, theme), %2$s is the slug of the wp asset, %3$s is the old version, %4$s is the new version.
			esc_html__(
				'The following script has been updated while upgrading %1$s %2$s from version %3$s to version %4$s: ',
				'no-unsafe-inline'
			),
			$type,
			$slug,
			$oldver,
			$newver
		);
		$msg_del = sprintf(
			// translators: %1$s is the type of wp asset (plugin, theme), %2$s is the slug of the wp asset, %3$s is the old version, %4$s is the new version.
			esc_html__(
				'The following script has been deleted while upgrading %1$s %2$s from version %3$s to version %4$s: ',
				'no-unsafe-inline'
			),
			$type,
			$slug,
			$oldver,
			$newver
		);

		$msg_unverified = sprintf(
			// translators: %1$s is the type of wp asset (plugin, theme), %2$s is the slug of the wp asset, %3$s is the old version, %4$s is the new version.
			esc_html__(
				'The following script could not be downloaded after upgrading %1$s %2$s from version %3$s to version %4$s: its hashes have been removed (Rehash it later): ',
				'no-unsafe-inline'
			),
			$type,
			$slug,
			$oldver,
			$newver
		);

		$scripts = self::get_external_scripts_by_slug( $type, $slug );
		if ( ! is_array( $scripts ) ) {
			return;
		}
		$sri = new \NUNIL\Nunil_SRI();
		foreach ( $scripts as $script ) {
			$new_src = self::new_src_attrib( $script->src_attrib, $oldver, $newver );
			if ( $new_src !== $script->src_attrib && false === DB::update_src_attrib( $script->ID, $new_src ) ) {
				continue;
			}
			$print_src = ( strlen( $new_src ) > 200 ) ? '<br>...' . substr( $new_src, -200 ) : $new_src;

			// The new URL (until 1.3.x the resources without hashes were checked at the old one).
			$response = $sri->fetch_resource( $new_src );
			$status   = is_wp_error( $response ) ? 0 : intval( wp_remote_retrieve_response_code( $response ) );

			if ( 404 === $status || 410 === $status ) {
				// The file is not in the new version.
				DB::ext_delete( $script->ID, true );
				Log::info( $msg_del . PHP_EOL . esc_html( $print_src ) );
				continue;
			}
			if ( 200 !== $status ) {
				// Network error or temporary answer: the row is kept, without the hashes of the old file
				// (until 1.3.x it kept them, and the new file was blocked by its integrity attribute).
				if ( Utils::is_resource_hash_needed( $script->directive, $script->tagname ) ) {
					DB::clear_ext_hashes( $script->ID );
				}
				Log::warning( $msg_unverified . PHP_EOL . esc_html( $print_src ) );
				continue;
			}
			if ( Utils::is_resource_hash_needed( $script->directive, $script->tagname ) ) {
				try {
					if ( $sri->put_hashes_in_db( $script->ID, true ) ) {
						Log::info( $msg_upd . PHP_EOL . esc_html( $print_src ) );
					}
				} catch ( Nunil_Exception $ex ) {
					DB::clear_ext_hashes( $script->ID );
					$ex->logexception();
				}
			}
		}
	}

	/**
	 * The URL of an asset with the new version
	 *
	 * Only the value of the ver parameter equal to the old version changes: until 1.3.x the old
	 * version was replaced everywhere in the URL (1.2 → 1.3 made ver=11.2 ver=11.3 and renamed
	 * jquery-1.2.min.js).
	 *
	 * @since 1.4.0
	 * @param string $src_attrib The URL.
	 * @param string $oldver     The old version of the wp asset.
	 * @param string $newver     The new version of the wp asset.
	 * @return string
	 */
	public static function new_src_attrib( $src_attrib, $oldver, $newver ) {
		if ( '' === $oldver || '' === $newver || $oldver === $newver ) {
			return $src_attrib;
		}
		$encoded = rawurlencode( $oldver );
		$pattern = '/([?&]ver=)(' . preg_quote( $oldver, '/' ) . ( $encoded !== $oldver ? '|' . preg_quote( $encoded, '/' ) : '' ) . ')(?=&|#|$)/';
		return (string) preg_replace_callback(
			$pattern,
			function ( $matches ) use ( $oldver, $newver ) {
				return $matches[1] . ( $matches[2] === $oldver ? $newver : rawurlencode( $newver ) );
			},
			$src_attrib
		);
	}
}
