<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/admin
 */

namespace NUNIL\admin;

use Error;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Lib_Utils as Utils;
use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Exception;

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/admin
 * @author     Giuseppe Foti <foti.giuseppe@gmail.com>
 */
class No_Unsafe_Inline_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      non-empty-string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * The managed csp src directives of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      array<string>    $managed_directives   The CSP directives managed by the plugin.
	 */
	private $managed_directives;

	/**
	 * WP_List_Table object.
	 *
	 * @since    1.0.0
	 * @access   public
	 * @var      \WP_List_Table    $show_table
	 */
	public $show_table;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param    non-empty-string $plugin_name        The name of this plugin.
	 * @param    string           $version            The version of this plugin.
	 * @param    array<string>    $managed_directives The CSP -src directives managed by this plugin.
	 */
	public function __construct( $plugin_name, $version, $managed_directives ) {
		$this->plugin_name        = $plugin_name;
		$this->version            = $version;
		$this->managed_directives = $managed_directives;
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 * @return void
	 */
	public function enqueue_styles(): void {
		$suffix = wp_scripts_get_suffix();
		$screen = get_current_screen();
		if ( ! is_null( $screen ) && 'settings_page_no-unsafe-inline' === $screen->id ) {
			wp_enqueue_style(
				$this->plugin_name,
				plugin_dir_url( __FILE__ ) . "css/no-unsafe-inline-admin$suffix.css",
				array(),
				$this->version,
				'all'
			);
		}
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$plugin->enqueue_common_scripts();
		$suffix = wp_scripts_get_suffix();

		$screen = get_current_screen();
		if ( ! is_null( $screen ) && 'settings_page_no-unsafe-inline' === $screen->id ) {
			wp_enqueue_script(
				$this->plugin_name,
				plugin_dir_url( __FILE__ ) . "js/no-unsafe-inline-admin$suffix.js",
				array( 'jquery', 'wp-i18n' ),
				$this->version,
				false
			);

			wp_localize_script(
				$this->plugin_name,
				'nunil_object',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
				)
			);
		}
	}

	/**
	 * Adds extra links to the plugin activation page
	 *
	 * @param  array<string> $meta   Extra meta links.
	 * @param  string        $file   Specific file to compare against the base plugin.
	 * @return array<string>          Return the meta links array
	 *
	 * @since    1.0.0
	 */
	public function nunil_get_extra_meta_links( $meta, $file ) {
		if ( NO_UNSAFE_INLINE_PLUGIN_BASENAME === $file ) {
			$meta[] = '<a href="https://wordpress.org/support/plugin/no-unsafe-inline/" target="_blank" rel="noopener noreferrer" title="' . __( 'Support', 'no-unsafe-inline' ) . '">' . __( 'Support', 'no-unsafe-inline' ) . '</a>';
			$meta[] = '<style>
			.nunil-stars{display:inline-block;color:#ffb900;position:relative;top:3px}
			.nunil-stars svg{fill:#ffb900}
			.nunil-stars svg:hover{fill:#ffb900}
			.nunil-stars svg:hover ~ svg{fill:none}
			</style>
			<a href="https://wordpress.org/support/plugin/no-unsafe-inline/reviews#new-post" target="_blank" rel="noopener noreferrer" title="' . __( 'Leave a review', 'no-unsafe-inline' ) . '"><i class="nunil-stars"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-star"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-star"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-star"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-star"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-star"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></i></a>';
		}
		return $meta;
	}

	/**
	 * Print the WordPress directory plugin links
	 *
	 * @param array<string> $actions Array with links.
	 *
	 * @return array<string>
	 * @since    1.0.0
	 */
	public function plugin_directory_links( $actions ) {
		$links   = array(
			'<a href="' . admin_url( 'options-general.php?page=no-unsafe-inline' ) . '">' . esc_html__( 'Settings', 'no-unsafe-inline' ) . '</a>',
			'<a href="https://wordpress.org/plugins/no-unsafe-inline/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'no-unsafe-inline' ) . '</a>',
		);
		$actions = array_merge( $actions, $links );
		return $actions;
	}

	/**
	 * Updates the plugin tables if the DB version changed
	 *
	 * This method is hooked on admin_init, before nunil_upgrade(): it does not depend on
	 * the plugin version, so that development versions are updated too. Then the normalized
	 * hashes are computed again if the forms of the tokens changed.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function upgrade_db(): void {
		DB::maybe_upgrade_db();
		DB::maybe_refresh_normalized_hashes();
	}

	/**
	 * Updates the plugin version number in the database
	 *
	 * This method is hooked on admin_init.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function nunil_upgrade(): void {
		$old_ver = get_option( 'no-unsafe-inline_version', '0' );
		$new_ver = NO_UNSAFE_INLINE_VERSION;

		if ( $old_ver === $new_ver ) {
			return;
		}
		// Calls the callback functions that have been added to the nunil_upgrade action hook.
		do_action( 'nunil_upgrade', $new_ver, $old_ver );
		update_option( 'no-unsafe-inline_version', $new_ver );
	}

	/**
	 * Updates the mu-plugin to the last one
	 *
	 * This method is hooked on nunil_upgrade.
	 *
	 * @since 1.0.1
	 * @param string $new_ver New plugin version.
	 * @param string $old_ver Old plugin version.
	 * @return void
	 */
	public function update_muplugin( $new_ver, $old_ver ): void {
		if ( $old_ver === $new_ver ) {
			return;
		}
		if ( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_installed() ) {
			\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
			\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
		}
	}

	/**
	 * Copies the mu-plugin again if it differs from the one of the plugin
	 *
	 * Hooked on admin_init: covers the updates that keep the version (development
	 * versions, files copied by hand), not seen by nunil_upgrade.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function refresh_outdated_muplugin(): void {
		if ( ! current_user_can( 'manage_options' ) || ! \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_outdated() ) {
			return;
		}
		try {
			\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
			\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
			Log::info( esc_html__( 'The mu-plugin of No unsafe-inline was different from the one of the plugin: it has been copied again.', 'no-unsafe-inline' ) );
		} catch ( \NUNIL\Nunil_Exception $ex ) {
			$ex->logexception();
		}
	}

	/**
	 * Adds new options to the database
	 *
	 * This method is hooked on nunil_upgrade.
	 *
	 * @since 1.0.2
	 * @param string $new_ver New plugin version.
	 * @param string $old_ver Old plugin version.
	 * @return void
	 */
	public function add_new_options( $new_ver, $old_ver ): void {
		if ( version_compare( $old_ver, '1.0.1', '<' ) ) {
			$options = (array) get_option( 'no-unsafe-inline' );
			if ( ! array_key_exists( 'max_response_header_size', $options ) ) {
				$options['max_response_header_size'] = 8192;
				update_option( 'no-unsafe-inline', $options );
			}
		}
		if ( version_compare( $old_ver, '1.1.0', '<' ) ) {
			$options = (array) get_option( 'no-unsafe-inline' );
			if ( ! array_key_exists( 'script-src_mode', $options ) ) {
				if ( ( array_key_exists( 'hash_in_script-src', $options ) && 1 === $options['hash_in_script-src'] ) ||
				( array_key_exists( 'hash_in_all', $options ) && 1 === $options['hash_in_all'] ) ) {
					$options['script-src_mode'] = 'hash';
				} else {
					$options['script-src_mode'] = 'nonce';
				}
				if ( array_key_exists( 'hash_in_script-src', $options ) ) {
					unset( $options['hash_in_script-src'] );
				}
			}
			if ( ! array_key_exists( 'style-src_mode', $options ) ) {
				if ( ( array_key_exists( 'hash_in_style-src', $options ) && 1 === $options['hash_in_style-src'] ) ||
				( array_key_exists( 'hash_in_all', $options ) && 1 === $options['hash_in_all'] ) ) {
					$options['style-src_mode'] = 'hash';
				} else {
					$options['style-src_mode'] = 'nonce';
				}
				if ( array_key_exists( 'hash_in_style-src', $options ) ) {
					unset( $options['hash_in_style-src'] );
				}
			}
			if ( ! array_key_exists( 'img-src_mode', $options ) ) {
				if ( ( array_key_exists( 'hash_in_img-src', $options ) && 1 === $options['hash_in_img-src'] ) ||
				( array_key_exists( 'hash_in_all', $options ) && 1 === $options['hash_in_all'] ) ) {
					$options['img-src_mode'] = 'hash';
				} else {
					$options['img-src_mode'] = 'none';
				}
				if ( array_key_exists( 'hash_in_img-src', $options ) ) {
					unset( $options['hash_in_img-src'] );
				}
			}
			unset( $options['hash_in_all'] );

			update_option( 'no-unsafe-inline', $options );
		}

		if ( version_compare( $old_ver, '1.1.2a', '<' ) ) {
			$options = (array) get_option( 'no-unsafe-inline' );
			if ( 'hash' === $options['style-src_mode'] ) {
				$options['style-src_mode'] = 'none';
			}
			/**
			 * In CSP3 hashes are only allowed for inline script, inline styles and external script
			 * but support for external styles or imgs in the specification has not been announced
			 * https://www.w3.org/TR/CSP3/#external-hash
			 */
			unset( $options['img-src_mode'] );

			update_option( 'no-unsafe-inline', $options );
		}
		if ( version_compare( $old_ver, '1.2.3', '<' ) ) {
			$options = (array) get_option( 'no-unsafe-inline' );
			if ( isset( $options['endpoints'] ) &&
				Utils::is_one_dimensional_string_array( $options['endpoints'] )
				) {
				$new_endpoint = array();
				foreach ( $options['endpoints'] as $index => $endpoint ) {
					$new_endpoint[] = array(
						'url'  => $endpoint,
						'name' => 'csp-endpoint-' . strval( $index ),
					);
				}
				$options['endpoints'] = $new_endpoint;
			}
			if ( isset( $options['use_reports'] ) && 1 === $options['use_reports'] ) {
				$options['use_report-to']           = 1;
				$options['add_Reporting-Endpoints'] = 1;
			}
			$options['capture_admin'] = 1;
			update_option( 'no-unsafe-inline', $options );
		}
		if ( version_compare( $old_ver, '1.2.6', '<' ) ) {
			$options = (array) get_option( 'no-unsafe-inline' );
			if ( ! array_key_exists( 'use_require-trusted-types-for', $options ) ) {
				$options['use_require-trusted-types-for'] = 0;
			}
			if ( ! array_key_exists( 'use_trusted-types', $options ) ) {
				$options['use_trusted-types'] = 0;
			}
			if ( ! array_key_exists( 'trusted-types', $options ) ) {
				$options['trusted-types'] = '';
			}
			update_option( 'no-unsafe-inline', $options );
		}
		if ( version_compare( $old_ver, '1.4.0', '<' ) ) {
			$options = (array) get_option( 'no-unsafe-inline' );
			if ( ! array_key_exists( 'violation_reports_per_minute', $options ) ) {
				$options['violation_reports_per_minute'] = \NUNIL\Nunil_Capture_CSP_Violations::DEFAULT_REPORTS_PER_MINUTE;
			}
			// Directives removed from CSP3 (prefetch-src): their options and base rules go away;
			// the rows already captured stay in the database, without effect.
			$base_rule = (array) get_option( 'no-unsafe-inline-base-rule', array() );
			foreach ( \NUNIL\includes\No_Unsafe_Inline::REMOVED_DIRECTIVES as $removed ) {
				unset( $options[ $removed . '_enabled' ], $base_rule[ $removed . '_base_rule' ] );
			}
			$options = self::dynamic_scripts_options_on_upgrade( $options );
			// Nonces in the admin area, whatever the modes of the public pages (request_options()).
			if ( ! array_key_exists( 'admin_nonces', $options ) ) {
				$options['admin_nonces'] = 1;
			}
			// Variants of the whitelisted contents recognized by their normalized hash.
			if ( ! array_key_exists( 'normalize_tokens', $options ) ) {
				$options['normalize_tokens'] = 1;
			}
			update_option( 'no-unsafe-inline', $options );
			update_option( 'no-unsafe-inline-base-rule', $base_rule );
		}
	}

	/**
	 * Options of the scripts added by scripts, for a site updated from 1.3.x
	 *
	 * Until 1.3.x no-unsafe-inline-fix-style.js (option fix_setattribute_style) gave the nonce
	 * to every <script> added with appendChild()/insertBefore() and to the <script> written
	 * with document.write(), with or without 'strict-dynamic'. Since 1.4.0 the first is
	 * no-unsafe-inline-strict-dynamic.js (option emulate_strict-dynamic, only with
	 * 'strict-dynamic', for the browsers that do not support it), the second the option
	 * nonce_document_write. The behaviour is kept where the new options allow it: both enabled
	 * with fix_setattribute_style and nonces for the scripts, the emulation only with
	 * 'strict-dynamic'. Without 'strict-dynamic' the scripts added with appendChild() no longer
	 * receive the nonce: a notice in the page of the plugin explains it
	 * (dynamic_scripts_notice()). The options already set are not changed.
	 *
	 * @since 1.4.0
	 * @param array<mixed> $options The options of the plugin.
	 * @return array<mixed>
	 */
	public static function dynamic_scripts_options_on_upgrade( array $options ): array {
		$had_nonces = isset( $options['fix_setattribute_style'] ) && 1 === Utils::safe_intval( $options['fix_setattribute_style'] ) && Utils::script_nonces_in_use( $options );
		if ( ! array_key_exists( 'nonce_document_write', $options ) ) {
			$options['nonce_document_write'] = $had_nonces ? 1 : 0;
		}
		if ( ! array_key_exists( 'emulate_strict-dynamic', $options ) ) {
			$strict_dynamic                    = isset( $options['use_strict-dynamic'] ) && 1 === Utils::safe_intval( $options['use_strict-dynamic'] );
			$options['emulate_strict-dynamic'] = ( $had_nonces && $strict_dynamic ) ? 1 : 0;
			if ( $had_nonces && ! $strict_dynamic ) {
				update_option( self::DYNAMIC_SCRIPTS_NOTICE_OPTION, 1, false );
			}
		}
		return $options;
	}

	/**
	 * Option that shows the notice about the scripts added by scripts, set by the update
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const DYNAMIC_SCRIPTS_NOTICE_OPTION = 'no-unsafe-inline_dynamic_scripts_notice';


	/**
	 * Cleanup occurences for unhashed external assets.
	 *
	 * This method is hooked on nunil_upgrade.
	 *
	 * @since 1.1.3
	 * @param string $new_ver New plugin version.
	 * @param string $old_ver Old plugin version.
	 * @return void
	 */
	public function delete_old_occurences( $new_ver, $old_ver ): void {
		if ( version_compare( $old_ver, '1.1.3', '<' ) ) {
			$externals = DB::get_external_rows();
			if ( ! is_null( $externals ) && count( $externals ) > 1 ) {
				foreach ( $externals as $ext_asset ) {
					if ( false === Utils::is_resource_hash_needed( strval( $ext_asset->directive ), strval( $ext_asset->tagname ) ) ) {
						DB::ext_occurences_delete( strval( $ext_asset->ID ) );
					}
				}
			}
		}
	}

	/**
	 * Alters the database structure.
	 *
	 * This method is hooked on nunil_upgrade.
	 *
	 * @since 1.1.4
	 * @param string $new_ver New plugin version.
	 * @param string $old_ver Old plugin version.
	 * @return void
	 */
	public function alter_database( $new_ver, $old_ver ): void {
		if ( version_compare( $old_ver, '1.1.4', '<' ) ) {
			DB::extend_ext_src_attrib_size();
		}
		if ( version_compare( $old_ver, '1.4.0', '<' ) ) {
			// The rows of the violation reports not whitelisted leave their clusters, and the
			// persistent models are trained again without them.
			DB::uncluster_report_rows();
		}
	}

	/**
	 * Update version and rehash plugin's assets after version update
	 *
	 * @since 1.0.2
	 * @param string $new_ver New plugin version.
	 * @param string $old_ver Old plugin version.
	 * @return void
	 */
	public function renew_plugin_assets( $new_ver, $old_ver ): void {
		$ids = DB::get_last_nunil_ids( $old_ver );
		if ( $ids ) {
			foreach ( $ids as $id ) {
				DB::update_nunil_version( $id->ID, $old_ver, $new_ver );
				try {
					$sri = new \NUNIL\Nunil_SRI();
					$sri->put_hashes_in_db( $id->ID, true );
				} catch ( Nunil_Exception $ex ) {
					$ex->logexception();
				}
			}
		}
		self::add_new_plugin_assets( $new_ver );
		DB::delete_legacy_nunil_assets( $new_ver );
	}

	/**
	 * Adds to the whitelist the files of the plugin loaded for the first time after an update
	 *
	 * The files of the plugin already known are renewed with their whitelist by
	 * renew_plugin_assets(), without asking the administrator again. A file added to the
	 * plugin (no-unsafe-inline-strict-dynamic.js in 1.4.0, loaded with emulate_strict-dynamic,
	 * that the update enables for the sites from 1.3.x with 'strict-dynamic') had no row: it
	 * was blocked on every page until the administrator whitelisted it. It gets the same trust
	 * as the other files of the plugin: its row is added, hashed and whitelisted, only if the
	 * file is loaded with the current options, it has no row yet, and the row of
	 * no-unsafe-inline-fix-style.js of the new version is whitelisted (the administrator
	 * trusts the scripts of the plugin). If the file cannot be fetched, the row stays out of
	 * the whitelist and the error is logged.
	 *
	 * @since 1.4.0
	 * @param string $new_ver New plugin version.
	 * @return void
	 */
	public static function add_new_plugin_assets( $new_ver ): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		if ( ! \NUNIL\includes\No_Unsafe_Inline::emulates_strict_dynamic( $options ) ) {
			return;
		}
		$suffix  = wp_scripts_get_suffix();
		$base    = plugin_dir_url( NO_UNSAFE_INLINE_PLUGIN_BASENAME );
		$trusted = DB::PLUGIN_ASSETS['fix-style'];
		$trusted = DB::get_ext_id( $trusted[0], $trusted[1], $base . sprintf( $trusted[2], $suffix ) . '?ver=' . $new_ver );
		if ( null === $trusted || ! DB::is_ext_whitelisted( $trusted ) ) {
			return;
		}
		$asset = DB::PLUGIN_ASSETS['strict-dynamic'];
		$url   = $base . sprintf( $asset[2], $suffix ) . '?ver=' . $new_ver;
		if ( null !== DB::get_ext_id( $asset[0], $asset[1], $url ) ) {
			return;
		}
		$id = DB::insert_ext_in_db( $asset[0], $asset[1], $url );
		if ( 0 === $id ) {
			return;
		}
		try {
			$sri = new \NUNIL\Nunil_SRI();
			if ( true === $sri->put_hashes_in_db( $id, true ) ) {
				DB::ext_whitelist( strval( $id ) );
			}
		} catch ( Nunil_Exception $ex ) {
			$ex->logexception();
		}
	}

	/**
	 * Creates the admin submenu.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function nunil_admin_options_submenu(): void {
		$edit = add_submenu_page(
			'options-general.php', // parent slug.
			__( 'Management of no-unsafe-inline settings', 'no-unsafe-inline' ), // page title.
			__( 'CSP settings', 'no-unsafe-inline' ),
			'manage_options', // capability.
			'no-unsafe-inline', // menu_slug.
			function () {
				$this->nunil_manage_options();
			} // callable.
		);

		add_action( 'load-' . $edit, array( $this, 'nunil_set_screen' ), 10, 0 );
	}

	/**
	 * Set the screen object.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function nunil_set_screen(): void {
		$current_screen = get_current_screen();
		if ( ! is_null( $current_screen ) ) {
			// Get the active tab from the $_GET param.
			$default_tab = null;
			$tab         = isset( $_GET['tab'] ) ? Utils::sanitize_text( $_GET['tab'] ) : $default_tab;

			$help_tabs = new \NUNIL\Nunil_Admin_Help_Tabs( $current_screen );

			switch ( $tab ) :
				case 'settings':
					$help_tabs->set_help_tabs( 'settings' );
					break;
				case 'base-rule':
					$help_tabs->set_help_tabs( 'base-rule' );
					break;
				case 'external':
					$help_tabs->set_help_tabs( 'external' );
					$args = array(
						'label'   => __( 'External scripts per page', 'no-unsafe-inline' ),
						'default' => 20,
						'option'  => 'nunil_external_per_page',
					);
					add_screen_option( 'per_page', $args );
					require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-external-list.php';
					$this->show_table = new \NUNIL\admin\partials\No_Unsafe_Inline_External_List();
					break;
				case 'inline':
					$help_tabs->set_help_tabs( 'inline' );
					$args = array(
						'label'   => __( 'Inline scripts per page', 'no-unsafe-inline' ),
						'default' => 20,
						'option'  => 'nunil_inline_per_page',
					);
					add_screen_option( 'per_page', $args );
					require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-inline-list.php';
					$this->show_table = new \NUNIL\admin\partials\No_Unsafe_Inline_Inline_List();
					break;
				case 'events':
					$help_tabs->set_help_tabs( 'events' );
					$args = array(
						'label'   => __( 'Events per page', 'no-unsafe-inline' ),
						'default' => 20,
						'option'  => 'nunil_events_per_page',
					);
					add_screen_option( 'per_page', $args );
					require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-events-list.php';
					$this->show_table = new \NUNIL\admin\partials\No_Unsafe_Inline_Events_List();
					break;
				case 'logs':
					$help_tabs->set_help_tabs( 'logs' );
					$args = array(
						'label'   => __( 'Logs per page', 'no-unsafe-inline' ),
						'default' => 50,
						'option'  => 'nunil_logs_per_page',
					);
					add_screen_option( 'per_page', $args );
					require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-admin-logs-table.php';
					$this->show_table = new \NUNIL\admin\partials\No_Unsafe_Inline_Admin_Logs_Table();
					break;
				default:
					$help_tabs->set_help_tabs( 'nunil-tools' );
				endswitch;
		}
	}

	/**
	 * Register the plugin options
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_options(): void {
		try {
			register_setting(
				'no-unsafe-inline_group',
				'no-unsafe-inline',
				array( $this, 'sanitize_options' )
			);
		} catch ( Nunil_Exception $ex ) {
			$ex->logexception();
		}

		add_settings_section(
			'no-unsafe-inline_fetch_directives_settings',
			esc_html__( 'Directives managed', 'no-unsafe-inline' ),
			array( $this, 'print_directives_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-1">',
				'after_section'  => '</div>',
			)
		);

		foreach ( $this->managed_directives as $src_directive ) {
			$args = array(
				'option_name' => $src_directive . '_enabled',
				// translators: %s is the CSP -src directive, as script-src.
				'label'       => $src_directive,
			);

			$id    = $src_directive . '_enabled';
			$title = $src_directive;

			add_settings_field(
				$id,
				$title,
				array( $this, 'print_directive_src_enabled' ), // $callback:  (callable) (Required) Function that fills the field with the desired form inputs. The function should echo its output.
				'no-unsafe-inline-options', // $page: (string) (Required) The slug-name of the settings page on which to show the section (general, reading, writing, ...).
				'no-unsafe-inline_fetch_directives_settings', // , // $section: (string) (Optional) The slug-name of the section of the settings page in which to show the box. Default value: 'default'
				$args // $args passed to the callback
			);
		}

		add_settings_section(
			'external_host_mode',
			esc_html__( 'External source identification', 'no-unsafe-inline' ),
			array( $this, 'print_external_host_mode_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-2">',
				'after_section'  => '',
			)
		);

		add_settings_field(
			'external_host_mode',
			esc_html__( 'External sources, base identification', 'no-unsafe-inline' ),
			array( $this, 'print_external_host_mode_option' ),
			'no-unsafe-inline-options',
			'external_host_mode'
		);

		/*** External source mode. */
		add_settings_section(
			'no-unsafe-inline_ext_mode',
			esc_html__( 'External source csp mode:', 'no-unsafe-inline' ),
			array( $this, 'print_ext_mode' ),
			'no-unsafe-inline-options'
		);

		add_settings_field(
			'script-src_mode',
			'script-src',
			array( $this, 'print_mode_for_script_src' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_ext_mode'
		);

		add_settings_field(
			'style-src_mode',
			'style-src',
			array( $this, 'print_mode_for_style_src' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_ext_mode'
		);

		/**
		 * In CSP3 hashes are only allowed for inline script, inline styles and external script
		 * but support for external styles or imgs in the specification has not been announced
		 * https://www.w3.org/TR/CSP3/#external-hash
		 * add_settings_field(
		 *  'img-src_mode',
		 *  'img-src',
		 *  array( $this, 'print_mode_for_img_src' ),
		 *  'no-unsafe-inline-options',
		 *  'no-unsafe-inline_ext_mode'
		 * );
		 */

		/*** Used hashes */
		add_settings_section(
			'no-unsafe-inline_algo_in_use',
			esc_html__( 'Select which hashes to use', 'no-unsafe-inline' ),
			array( $this, 'print_algo_in_use' ),
			'no-unsafe-inline-options'
		);

		add_settings_field(
			'sri_sha256',
			esc_html__( 'sha256', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_algo_in_use',
			array(
				'option_name' => 'sri_sha256',
				'label'       => __( 'Use sha256 hashes in csp and integrity attribute.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'sri_sha384',
			esc_html__( 'sha384', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_algo_in_use',
			array(
				'option_name' => 'sri_sha384',
				'label'       => __( 'Use sha384 hashes in csp and integrity attribute.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'sri_sha512',
			esc_html__( 'sha512', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_algo_in_use',
			array(
				'option_name' => 'sri_sha512',
				'label'       => __( 'Use sha512 hashes in csp and integrity attribute.', 'no-unsafe-inline' ),
			)
		);

		/*** SRI section. */
		add_settings_section(
			'no-unsafe-inline_use_sri',
			esc_html__( 'Use Subresource Integrity', 'no-unsafe-inline' ),
			array( $this, 'print_use_sri_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'sri_script',
			esc_html__( 'SRI for <script>', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_use_sri',
			array(
				'option_name' => 'sri_script',
				'label'       => __( 'Add integrity attribute to external resources loaded by <script> tag.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'sri_link',
			esc_html__( 'SRI for <link>', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_use_sri',
			array(
				'option_name' => 'sri_link',
				'label'       => __( 'Add integrity attribute to external resources loaded by <link> tag.', 'no-unsafe-inline' ),
			)
		);

		/*** Inline script mode section. */
		add_settings_section(
			'no-unsafe-inline_inline_script_mode',
			esc_html__( 'Inline script mode', 'no-unsafe-inline' ),
			array( $this, 'print_inline_script_mode_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-3">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'inline_scripts_mode',
			esc_html__( 'Inline script mode', 'no-unsafe-inline' ),
			array( $this, 'print_inline_script_mode_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_inline_script_mode'
		);

		/*** Start misc section */
		add_settings_section(
			'no-unsafe-inline_misc',
			esc_html__( 'Misc options', 'no-unsafe-inline' ),
			array( $this, 'print_misc_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-4">',
				// 'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'use_strict-dynamic',
			esc_html__( 'Use strict-dynamic for <script>', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'use_strict-dynamic',
				// translators: strict-dynamic link.
				'label'       => sprintf( __( 'Add %s in script-src and default-src.', 'no-unsafe-inline' ), '<a href="https://www.w3.org/TR/CSP3/#strict-dynamic-usage" target="_blank" rel="noopener noreferrer">\'strict-dynamic\'</a>' ) . '<br>' . sprintf(
					// translators: %1$s and %2$s are link to external websites.
					__( 'This is only partially supported in Mozilla/Firefox. Read %1$s and %2$s', 'no-unsafe-inline' ),
					'<a href="https://bugzilla.mozilla.org/show_bug.cgi?id=1409200#c6" target="_blank" rel="noopener noreferrer">https://bugzilla.mozilla.org/show_bug.cgi?id=1409200#c6</a>',
					'<a href="https://webcompat.com/issues/85780" target="_blank" rel="noopener noreferrer">https://webcompat.com/issues/85780</a>'
				),
			)
		);

		add_settings_field(
			'emulate_strict-dynamic',
			esc_html__( 'Emulate strict-dynamic in the browsers that do not support it', 'no-unsafe-inline' ),
			array( $this, 'print_emulate_strict_dynamic' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc'
		);

		add_settings_field(
			'nonce_document_write',
			esc_html__( 'Allow the scripts written with document.write() and in the documents created by scripts', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'nonce_document_write',
				'label'       => __( 'Give the nonce to the &lt;script&gt; written with document.write() and document.writeln() by the scripts of your pages, and to those in the HTML of the documents that they create as blob: (for example the canvas of the block editor) (option "Fix the use of setAttribute(\'style\')…" needed; only with nonces for the scripts). For old code, as some advertising code, and for the scripts of the block editor canvas: \'strict-dynamic\' does not allow these scripts, and with this option also a &lt;script&gt; that an attacker managed to pass to document.write() or to such a document runs.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'no-unsafe-inline_upgrade_insecure',
			esc_html__( 'Set upgrade-insecure-requests directive', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'no-unsafe-inline_upgrade_insecure',
				// translators: upgrade-insecure-requests link.
				'label'       => sprintf( __( 'Set the CSP directive: %s', 'no-unsafe-inline' ), '<a href="https://www.w3.org/TR/upgrade-insecure-requests/" target="_blank" rel="noopener noreferrer"><b>upgrade-insecure-requests</b></a>' ),
			)
		);

		add_settings_field(
			'protect_admin',
			esc_html__( 'Enforce policy in admin', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'protect_admin',
				'label'       => __( 'Enforce the policy when true === is_admin().', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'admin_nonces',
			esc_html__( 'Use nonces in admin', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'admin_nonces',
				'default'     => 1,
				'label'       => __( 'In the admin area, use nonces for inline scripts and styles, external scripts and external styles, whatever the modes chosen for the public pages. The admin area never goes through a page cache. Only with "Enforce policy in admin".', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'capture_admin',
			esc_html__( 'Collect data in admin pages', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'capture_admin',
				'label'       => __( 'Capture data when true === is_admin().', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'use_unsafe-hashes',
			// translators: %s is unsafe-hashes link to w3.org site.
			sprintf( esc_html__( 'Leave the event handler and style attributes in place and allow them by hash (\'%s\')', 'no-unsafe-inline' ), '<a href="https://www.w3.org/TR/CSP3/#unsafe-hashes-usage" target="_blank" rel="noopener noreferrer">unsafe-hashes</a>' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'use_unsafe-hashes',
				'label'       => __( 'Disabled (recommended): the whitelisted event handler and style attributes are moved to a script and a stylesheet injected in the page. Enabled: they stay in place and their hashes go in the policy, with \'unsafe-hashes\'. Enable it only if a theme or a plugin does not work with the moved attributes.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'fix_setattribute_style',
			sprintf(
			// translators: %1$s is setAttribute link, %2$s is jQuery htmlPrefilte link.
				esc_html__( 'Fix the use of %1$s in 3th party libraries and override %2$s', 'no-unsafe-inline' ),
				'<a href="https://csplite.com/csp/test343/" target="_blank" rel="noopener noreferrer">setAttribute(\'style\')</a>',
				'<a href="https://csplite.com/csp/test433/" target="_blank" rel="noopener noreferrer">jQuery htmlPrefilter()(\'style\')</a>'
			),
			array( $this, 'print_fix_setattribute_style' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc'
		);

		add_settings_field(
			'add_wl_by_cluster_to_db',
			esc_html__( 'Add to the database the scripts authorized by classification in a whitelisted cluster.', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'add_wl_by_cluster_to_db',
				'label'       => __( 'Add auto-authorized scripts in db.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'normalize_tokens',
			esc_html__( 'Recognize the variants of the whitelisted scripts that differ only in nonces and times.', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc',
			array(
				'option_name' => 'normalize_tokens',
				'default'     => 1,
				'label'       => __( 'Normalize the tokens of inline scripts.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'max_response_header_size',
			esc_html__( 'Define the max response HTTP header size, based on your server / hosting provider.', 'no-unsafe-inline' ),
			array( $this, 'print_max_response_header_size' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_misc'
		);

		add_settings_section(
			'no-unsafe-inline_trusted_types_api',
			esc_html__( 'Trusted Types API', 'no-unsafe-inline' ),
			array( $this, 'print_trusted_types_api_section' ),
			'no-unsafe-inline-options',
			array(
				// 'before_section' => '<div id="nunil-options-tabs-4">',
				'after_section' => '</div>',
			)
		);

		add_settings_field(
			'use_require-trusted-types-for',
			// translators: %s is require-trusted-types-for link to w3.org site.
			esc_html__( 'Add require-trusted-types-for \'script\'', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_trusted_types_api',
			array(
				'option_name' => 'use_require-trusted-types-for',
				'label'       => sprintf(
					// translators: %s is require-trusted-types-for link to w3.org site.
					esc_html__(
						'\'%s\' directive configures the Trusted Types framework for all the injection sinks of certain groups in a current realm. Currently, only the enforcement for DOM XSS injection sinks is specified, so the only value admitted is \'script\'.',
						'no-unsafe-inline'
					),
					'<a href="https://www.w3.org/TR/trusted-types/#require-trusted-types-for-directive" target="_blank" rel="noopener noreferrer">require-trusted-types-for</a>'
				),
			)
		);

		add_settings_field(
			'use_trusted-types',
			esc_html__( 'Add trusted-types', 'no-unsafe-inline' ),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_trusted_types_api',
			array(
				'option_name' => 'use_trusted-types',
				'label'       => sprintf(
					// translators: %s is trusted-types link to w3.org site.
					esc_html__( '\'%s\' controls the creation of Trusted Type policies.', 'no-unsafe-inline' ),
					'<a href="https://www.w3.org/TR/trusted-types/#trusted-types-csp-directive" target="_blank" rel="noopener noreferrer">trusted-types</a>'
				),
			)
		);

		add_settings_field(
			'trusted-types',
			esc_html__( 'trusted-types value (Trusted Types policy names, and keywords)', 'no-unsafe-inline' ),
			array( $this, 'print_trusted_types' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_trusted_types_api'
		);

		/*** Start report section */
		add_settings_section(
			'no-unsafe-inline_report',
			esc_html__( 'Violations report options', 'no-unsafe-inline' ),
			array( $this, 'print_report_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-5">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'use_reports',
			esc_html__( 'Report CSP violations to endpoints', 'no-unsafe-inline' ),
			array( $this, 'print_use_reports' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report'
		);

		add_settings_field(
			'use_report-uri',
			sprintf(
			// translators: %1$s is report-uri link.
				esc_html__( 'Use %1$s reporting directive (deprecated)', 'no-unsafe-inline' ),
				'<a href="https://www.w3.org/TR/CSP3/#directive-report-uri" target="_blank" rel="noopener noreferrer">report-uri</a>'
			),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report',
			array(
				'option_name' => 'use_report-uri',
				'label'       => __( 'Use the report-uri directive to send reports to a URI.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'use_report-to',
			sprintf(
			// translators: %1$s is report-uri link.
				esc_html__( 'Use %1$s reporting directive', 'no-unsafe-inline' ),
				'<a href="https://www.w3.org/TR/CSP3/#directive-report-to" target="_blank" rel="noopener noreferrer">report-to</a>'
			),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report',
			array(
				'option_name' => 'use_report-to',
				'label'       => __( 'Use the report-to directive to send reports to a URI.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'group_name',
			esc_html__( 'CSP Reporting Endpoint Name', 'no-unsafe-inline' ),
			array( $this, 'print_group_name' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report'
		);

		add_settings_field(
			'add_Reporting-Endpoints',
			sprintf(
				// translators: %1$s is report-uri link.
				esc_html__( 'Add the %1$s response header field to define the reporting endpoints.', 'no-unsafe-inline' ),
				'<a href="https://www.w3.org/TR/reporting-1/#header" target="_blank" rel="noopener noreferrer">Reporting-Endpoints</a>'
			),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report',
			array(
				'option_name' => 'add_Reporting-Endpoints',
				'label'       => esc_html__( 'Add the Reporting-Endpoints response header field to define a set of reporting endpoints for a document or a worker script.', 'no-unsafe-inline' ) .
				'<br>' . __( 'This is a standard feature included in the Reporting API v1.', 'no-unsafe-inline' ),
			)
		);

		add_settings_field(
			'add_Report-To',
			sprintf(
			// translators: %1$s is report-uri link.
				esc_html__( 'Add the %1$s response header field to define the reporting endpoints (legacy and deprecated)', 'no-unsafe-inline' ),
				'<a href="https://www.w3.org/TR/2016/NOTE-reporting-1-20160607/#header" target="_blank" rel="noopener noreferrer">Report-To</a>'
			),
			array( $this, 'print_toggle_option' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report',
			array(
				'option_name' => 'add_Report-To',
				'label'       => sprintf(
					__( 'Add the Report-To response header field to instruct the user agent to store a reporting endpoints for an origin.', 'no-unsafe-inline' ) .
					'<br>' . __( 'This is a legacy and deprecated feature, never standardized and included in the Reporting API v0.', 'no-unsafe-inline' ) .
					// translators: %s is a link.
					'<br>' . __( 'See %s.', 'no-unsafe-inline' ),
					'<a href="https://developer.chrome.com/blog/reporting-api-migration" target="_blank" rel="noopener noreferrer">Migrate to Reporting API v1</a>'
				),
			)
		);

		add_settings_field(
			'max_age',
			esc_html__( 'Max age', 'no-unsafe-inline' ),
			array( $this, 'print_max_age' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report'
		);

		add_settings_field(
			'endpoints',
			esc_html__( 'Endpoints', 'no-unsafe-inline' ),
			array( $this, 'print_endpoints' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report'
		);

		add_settings_field(
			'violation_reports_per_minute',
			esc_html__( 'Reports accepted from each client in a minute, while capturing', 'no-unsafe-inline' ),
			array( $this, 'print_violation_reports_per_minute' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_report'
		);

		/*** Logging section */
		add_settings_section(
			'no-unsafe-inline_logs',
			esc_html__( 'Logs', 'no-unsafe-inline' ),
			array( $this, 'print_logs_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-6">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'log_driver',
			esc_html__( 'Log driver', 'no-unsafe-inline' ),
			array( $this, 'print_log_driver' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_logs'
		);

		add_settings_field(
			'log_level',
			esc_html__( 'Log level', 'no-unsafe-inline' ),
			array( $this, 'print_log_level' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_logs'
		);

		/*** Start deactivate section */
		add_settings_section(
			'no-unsafe-inline_deactivate',
			esc_html__( 'Deactivation options', 'no-unsafe-inline' ),
			array( $this, 'print_deactivate_section' ),
			'no-unsafe-inline-options',
			array(
				'before_section' => '<div id="nunil-options-tabs-7">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'remove_tables',
			esc_html__( 'Remove tables', 'no-unsafe-inline' ),
			array( $this, 'print_remove_tables' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_deactivate'
		);

		add_settings_field(
			'remove_options',
			esc_html__( 'Remove options', 'no-unsafe-inline' ),
			array( $this, 'print_remove_options' ),
			'no-unsafe-inline-options',
			'no-unsafe-inline_deactivate'
		);
	}

	/**
	 * Adds option name on option title in the settings page, to make it easier to find the option in the database.
	 *
	 * Only on the settings page of the plugin: the IDs of its fields are the names of the
	 * options in no-unsafe-inline.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function add_option_name_to_option_title(): void {
		/**
		 * Fields registered by add_settings_field(), by page and section.
		 *
		 * @var array<string, array<string, array<string, array{title: string}>>> $wp_settings_fields
		 */
		global $wp_settings_fields;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'settings_page_no-unsafe-inline' !== $screen->id ) {
			return;
		}
		$page = 'no-unsafe-inline-options';
		if ( empty( $wp_settings_fields[ $page ] ) ) {
			return;
		}
		foreach ( $wp_settings_fields[ $page ] as $section_id => $fields ) {
			foreach ( array_keys( $fields ) as $field_id ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- only the titles of the fields of this plugin's settings page.
				$wp_settings_fields[ $page ][ $section_id ][ $field_id ]['title'] .= sprintf(
					'<br><code class="nunil_options_option_name">%s</code>',
					esc_html( $field_id )
				);
			}
		}
	}

	/**
	 * Register the plugin tools status
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_tools_status(): void {
		register_setting(
			'no-unsafe-inline_tools_group',
			'no-unsafe-inline-tools',
			array( $this, 'sanitize_tools' )
		);

		add_settings_section(
			'no-unsafe-inline-tools-status',
			esc_html__( 'No unsafe-inline tools', 'no-unsafe-inline' ),
			array( $this, 'print_tools_section' ),
			'no-unsafe-inline-tools-page'
		);

		add_settings_field(
			'capture_enabled',
			esc_html__( 'Enable tag capture', 'no-unsafe-inline' ),
			array( $this, 'print_capture_enabled' ),
			'no-unsafe-inline-tools-page',
			'no-unsafe-inline-tools-status'
		);

		add_settings_field(
			'test_policy',
			esc_html__( 'Test current csp policy', 'no-unsafe-inline' ),
			array( $this, 'print_test_policy' ),
			'no-unsafe-inline-tools-page',
			'no-unsafe-inline-tools-status'
		);

		add_settings_field(
			'enable_protection',
			esc_html__( 'Enable csp protection', 'no-unsafe-inline' ),
			array( $this, 'print_enable_protection' ),
			'no-unsafe-inline-tools-page',
			'no-unsafe-inline-tools-status'
		);
	}


	/**
	 * Register the base rules
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_base_rule(): void {
		$options = (array) get_option( 'no-unsafe-inline' );

		register_setting(
			'no-unsafe-inline_base_rule_group',
			'no-unsafe-inline-base-rule',
			array( $this, 'sanitize_base_rule' )
		);

		register_setting(
			'no-unsafe-inline_base_rule_group',
			\NUNIL\includes\No_Unsafe_Inline::ADMIN_BASE_RULE_OPTION,
			array( $this, 'sanitize_base_rule_admin' )
		);

		add_settings_section(
			'no-unsafe-inline-base-rule-section',
			esc_html__( 'Base CSP rules', 'no-unsafe-inline' ),
			array( $this, 'print_base_rule_section' ),
			'no-unsafe-inline-base-rule-page'
		);

		foreach ( $this->managed_directives as $directive ) {
			$setting_name = $directive . '_enabled';

			// Show only enabled rules directives.
			if ( 1 === $options[ $setting_name ] ) {
				$args = array(
					'option_name' => $directive . '_base_rule',
					'label'       => sprintf(
						// translators: %s is the CSP directive, like script-src.
						esc_html__( 'Base rules for the %s directive.', 'no-unsafe-inline' ),
						$directive
					),
				);

				add_settings_field(
					$args['option_name'],
					// translators: %s is the CSP directive, like script-src.
					sprintf( esc_html__( 'Base %s sources', 'no-unsafe-inline' ), '<a href="https://www.w3.org/TR/CSP3/#directive-' . $directive . '" target="_blank" rel="noopener noreferrer">' . $directive . '</a>' ),
					array( $this, 'print_base_rule' ),
					'no-unsafe-inline-base-rule-page',
					'no-unsafe-inline-base-rule-section',
					$args
				);
			}
		}
	}

	/**
	 * Sanitize the settings
	 *
	 * The returned array is the sanitized settings and should be in the format:
	 * array<string, string|int|array<int, array{url: string, name: string}>>
	 * Using mixed, because get_option() returns mixed and we need to merge it with array.
	 *
	 * @throws \NUNIL\Nunil_Exception Main option is not an array.
	 * @param array<mixed> $input Contains the settings.
	 * @return array<mixed>
	 */
	public function sanitize_options( $input ) {
		// This field is used just to populate array of endpoints in UI.
		unset( $input['new_endpoint'] );

		$new_input = array();

		$options = (array) get_option( 'no-unsafe-inline' );
		if ( empty( $options ) ) {
			throw new Nunil_Exception( esc_html__( 'The wp-option no-unsafe-inline is not an array', 'no-unsafe-inline' ) );
		}

		// Checkboxes.
		$admitted_values   = array( 0, 1, 'on' );
		$check_box_options = array();
		foreach ( $this->managed_directives as $directive ) {
			array_push( $check_box_options, $directive . '_enabled' );
		}
		array_push(
			$check_box_options,
			'sri_sha256',
			'sri_sha384',
			'sri_sha512',
			'sri_script',
			'sri_link',
			'use_strict-dynamic',
			'emulate_strict-dynamic',
			'nonce_document_write',
			'no-unsafe-inline_upgrade_insecure',
			'protect_admin',
			'admin_nonces',
			'capture_admin',
			'use_unsafe-hashes',
			'fix_setattribute_style',
			'add_wl_by_cluster_to_db',
			'normalize_tokens',
			'use_reports',
			'use_report-to',
			'use_report-uri',
			'add_Reporting-Endpoints',
			'add_Report-To',
			'remove_tables',
			'remove_options',
			'use_require-trusted-types-for',
			'use_trusted-types'
		);

		foreach ( $check_box_options as $option_name ) {
			if ( ! isset( $input[ $option_name ] ) ) {
				$new_input[ $option_name ] = 0;
			} elseif ( ! in_array( $input[ $option_name ], $admitted_values, true ) ) {
				$new_input[ $option_name ] = 0;
			} elseif ( 'on' === $input[ $option_name ] ) {
				$new_input[ $option_name ] = 1;
			} else {
				$new_input[ $option_name ] = $input[ $option_name ];
			}
		}

		// Without protect_admin the field of admin_nonces is disabled, so it is not sent: keep the
		// stored value (default 1), used again when the admin area is protected.
		if ( 0 === $new_input['protect_admin'] ) {
			$new_input['admin_nonces'] = 0 === Utils::safe_intval( $options['admin_nonces'] ?? 1 ) ? 0 : 1;
		}

		// The emulation of 'strict-dynamic' only with 'strict-dynamic'.
		if ( 1 === $new_input['emulate_strict-dynamic'] && 1 !== $new_input['use_strict-dynamic'] ) {
			$new_input['emulate_strict-dynamic'] = 0;
			self::settings_message( 'no-unsafe-inline', 'nunil_emulate_strict_dynamic', esc_html__( 'The emulation of \'strict-dynamic\' needs \'strict-dynamic\': it has been disabled.', 'no-unsafe-inline' ), 'warning' );
		}

		// One hash has to be selected, if we are using SRI or hashes for CSP.
		if (
		(
		! empty( $input['sri_script'] ) ||
		! empty( $input['sri_link'] ) ||

		/**
		 * In CSP3 hashes are only allowed for inline script, inline styles and external script
		 * but support for external styles or imgs in the specification has not been announced.
		 *
		 * See: https://www.w3.org/TR/CSP3/#external-hash
		 */
		// 'hash' === $input['script-src_mode'] ||
		// 'hash' === $input['img-src_mode']

		( isset( $input['script-src_mode'] ) && 'hash' === $input['script-src_mode'] )

		) &&
		(
		empty( $input['sri_sha256'] ) &&
		empty( $input['sri_sha384'] ) &&
		empty( $input['sri_sha512'] )
		)
		) {
			$new_input['sri_sha256'] = 1;
		}

		// Radio.
		$new_input['inline_scripts_mode'] = self::radio_value( $input, $options, 'inline_scripts_mode', array( 'nonce', 'sha256', 'sha384', 'sha512' ), 'nonce' );
		$new_input['external_host_mode']  = self::radio_value( $input, $options, 'external_host_mode', array( 'host', 'sch-host', 'domain', 'resource' ), 'sch-host' );
		$new_input['script-src_mode']     = self::radio_value( $input, $options, 'script-src_mode', array( 'nonce', 'hash', 'none' ), 'nonce' );

		/*
		 * In CSP3 a hash allows an external script only if the script has an integrity attribute
		 * with the same hash: with script-src_mode = hash the integrity has to be added to scripts.
		 */
		if ( 'hash' === $new_input['script-src_mode'] && 1 !== $new_input['sri_script'] ) {
			$new_input['sri_script'] = 1;
			if ( 0 === $new_input['sri_sha256'] && 0 === $new_input['sri_sha384'] && 0 === $new_input['sri_sha512'] ) {
				$new_input['sri_sha256'] = 1;
			}
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error(
					'no-unsafe-inline',
					'nunil-sri-script-for-hash',
					esc_html__( 'Subresource Integrity for scripts has been enabled: with hashes for external scripts, browsers allow a script only if it has an integrity attribute with the same hash.', 'no-unsafe-inline' ),
					'info'
				);
			}
		}

		$new_input['style-src_mode'] = self::radio_value( $input, $options, 'style-src_mode', array( 'nonce', 'none' ), 'nonce' );
		/**
		 * In CSP3 hashes are only allowed for inline script, inline styles and external script
		 * but support for external styles or imgs in the specification has not been announced
		 * https://www.w3.org/TR/CSP3/#external-hash
		 *
		 * $img_src_mode = array( 'hash', 'none' );
		 * if ( in_array( $input['img-src_mode'], $img_src_mode, true ) ) {
		 *  $new_input['img-src_mode'] = $input['img-src_mode'];
		 * } else {
		 *  $new_input['img-src_mode'] = 'none';
		 * }
		 */

		// text.
		if ( isset( $input['group_name'] ) && is_string( $input['group_name'] ) ) {
			$group_name = Utils::reporting_name( sanitize_text_field( $input['group_name'] ) );
			if ( '' === $group_name ) {
				$group_name = 'csp-endpoint';
			}
			if ( $group_name !== $input['group_name'] && '' !== trim( $input['group_name'] ) ) {
				self::settings_message(
					'no-unsafe-inline',
					'nunil-group-name',
					sprintf(
						// translators: %1$s is the name entered, %2$s is the name saved.
						esc_html__( 'The group name %1$s has been saved as %2$s: in the Reporting-Endpoints header the names can have only lowercase letters, digits and _ - . * and have to begin with a letter.', 'no-unsafe-inline' ),
						esc_html( $input['group_name'] ),
						esc_html( $group_name )
					),
					'warning'
				);
			}
			$new_input['group_name'] = $group_name;
		}

		if ( isset( $input['max_age'] ) ) {
			$filtered_value = filter_var(
				$input['max_age'],
				FILTER_VALIDATE_INT,
				array( 'options' => array( 'min_range' => 0 ) )
			);
			if ( false !== $filtered_value ) {
				$new_input['max_age'] = $filtered_value;
			} else {
				self::settings_message(
					'no-unsafe-inline',
					'max_age',
					esc_html__( 'The max_age of the Report-To header has to be a whole number of seconds, 0 or more: the previous value has been kept.', 'no-unsafe-inline' )
				);
			}
		}

		$admitted_log_drivers = array(
			'db',
			'errorlog',
		);
		if ( isset( $input['log_driver'] ) && is_string( $input['log_driver'] ) ) {
			if ( in_array( $input['log_driver'], $admitted_log_drivers, true ) ) {
				$new_input['log_driver'] = sanitize_text_field( $input['log_driver'] );
			}
		}

		$admitted_log_levels = array(
			'error',
			'warning',
			'info',
			'debug',
		);
		if ( isset( $input['log_level'] ) && is_string( $input['log_level'] ) ) {
			if ( in_array( $input['log_level'], $admitted_log_levels, true ) ) {
				$new_input['log_level'] = sanitize_text_field( $input['log_level'] );
			}
		}

		if ( isset( $input['endpoints'] ) && is_array( $input['endpoints'] ) ) {
			$new_input['endpoints'] = $this->sanitize_endpoints( $input['endpoints'] );

			// If the array has only one value, the name should be set to the group name (if any).
			if ( 1 === count( $new_input['endpoints'] ) && isset( $new_input['group_name'] ) && ! empty( $new_input['group_name'] ) ) {
				$new_input['endpoints'][0]['name'] = $new_input['group_name'];
			}
		} else {
			$new_input['endpoints'] = array();
		}

		/*
		 * Without use_reports the fields of the reports are disabled, so the browser does not
		 * send them: keep the stored values (until 1.3.x the options were saved as 0 and the
		 * endpoints were deleted). group_name and max_age, when missing, are already kept.
		 */
		if ( 0 === $new_input['use_reports'] ) {
			foreach ( array( 'use_report-uri', 'use_report-to', 'add_Report-To', 'add_Reporting-Endpoints' ) as $option_name ) {
				$new_input[ $option_name ] = 1 === Utils::safe_intval( $options[ $option_name ] ?? 0 ) ? 1 : 0;
			}
			if ( ! isset( $input['endpoints'] ) ) {
				$new_input['endpoints'] = ( isset( $options['endpoints'] ) && is_array( $options['endpoints'] ) ) ? $options['endpoints'] : array();
			}
		}

		if ( isset( $input['max_response_header_size'] ) ) {
			$filtered_value = filter_var(
				$input['max_response_header_size'],
				FILTER_VALIDATE_INT,
				array( 'options' => array( 'min_range' => 0 ) )
			);
			if ( false !== $filtered_value ) {
				$new_input['max_response_header_size'] = $filtered_value;
			} else {
				self::settings_message(
					'no-unsafe-inline',
					'max_response_header_size',
					esc_html__( 'The maximum size of the response headers has to be a whole number of bytes, 0 or more: the previous value has been kept.', 'no-unsafe-inline' )
				);
			}
		}
		if ( isset( $input['violation_reports_per_minute'] ) ) {
			$filtered_value = filter_var(
				$input['violation_reports_per_minute'],
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 0,
						'max_range' => \NUNIL\Nunil_Capture_CSP_Violations::MAX_REPORTS_PER_MINUTE,
					),
				)
			);
			if ( false !== $filtered_value ) {
				$new_input['violation_reports_per_minute'] = $filtered_value;
			} else {
				add_settings_error(
					'no-unsafe-inline',
					'violation_reports_per_minute',
					sprintf(
						// translators: %d is the highest value accepted.
						esc_html__( 'The reports accepted from each client in a minute have to be a whole number from 0 to %d: the previous value has been kept.', 'no-unsafe-inline' ),
						\NUNIL\Nunil_Capture_CSP_Violations::MAX_REPORTS_PER_MINUTE
					)
				);
			}
		}
		if ( isset( $input['trusted-types'] ) && is_string( $input['trusted-types'] ) ) {
			$dropped                    = array();
			$new_input['trusted-types'] = Utils::sanitize_trusted_types( $input['trusted-types'], $dropped );
			if ( ! empty( $dropped ) ) {
				self::settings_message(
					'no-unsafe-inline',
					'nunil-trusted-types',
					sprintf(
						// translators: %s is a list of values.
						esc_html__( 'Values removed from trusted-types (only policy names, \'allow-duplicates\', \'none\' and * are accepted): %s', 'no-unsafe-inline' ),
						esc_html( implode( ' ', $dropped ) )
					),
					'warning'
				);
			}
		}

		$new_options = array_merge( $options, $new_input );

		return $new_options;
	}

	/**
	 * Value of a radio option: the input if admitted, otherwise the saved value if admitted, otherwise the default
	 *
	 * @since 1.4.0
	 * @param array<mixed>  $input    The input.
	 * @param array<mixed>  $options  The saved options.
	 * @param string        $name     The option.
	 * @param array<string> $admitted The admitted values.
	 * @param string        $fallback The default.
	 * @return string
	 */
	private static function radio_value( $input, $options, $name, $admitted, $fallback ) {
		if ( isset( $input[ $name ] ) && in_array( $input[ $name ], $admitted, true ) ) {
			return $input[ $name ];
		}
		if ( ! isset( $input[ $name ] ) && isset( $options[ $name ] ) && in_array( $options[ $name ], $admitted, true ) ) {
			return $options[ $name ];
		}
		return $fallback;
	}

	/**
	 * Adds a message to the settings page (if available)
	 *
	 * @since 1.4.0
	 * @param string $setting The setting.
	 * @param string $code    The code of the message.
	 * @param string $message The message, already escaped.
	 * @param string $type    error, warning, success or info.
	 * @return void
	 */
	private static function settings_message( $setting, $code, $message, $type = 'error' ): void {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( $setting, $code, $message, $type );
		}
	}

	/**
	 * Sanitizes the reporting endpoints
	 *
	 * URL: esc_url_raw() only (percent-encoded octets kept), a potentially trustworthy URL,
	 * without ";" and "," (they would end the report-uri directive or the policy). Name: a
	 * valid name of Reporting-Endpoints (see Utils::reporting_name()), unique (-2, -3… for
	 * the duplicates). The endpoints not accepted are listed in a message.
	 *
	 * @since 1.4.0
	 * @param array<mixed> $endpoints The endpoints of the input.
	 * @return array<int, array{url: string, name: string}>
	 */
	private function sanitize_endpoints( $endpoints ) {
		$sanitized = array();
		$rejected  = array();
		$renamed   = array();
		$names     = array();
		foreach ( $endpoints as $endpoint ) {
			if ( ! is_array( $endpoint ) || ! array_key_exists( 'url', $endpoint ) || ! array_key_exists( 'name', $endpoint ) ) {
				continue;
			}
			$url = esc_url_raw( trim( Utils::safe_strval( $endpoint['url'] ) ) );
			/**
			 * Since trustworthy depends on user agent, we shouldnt' limit to https only.
			 * However almost all browsers consider only https as trustworthy to deply a report.
			 *
			 * See: https://w3c.github.io/reporting/#header
			 * See: https://w3c.github.io/webappsec-secure-contexts/#is-origin-trustworthy
			 */
			if ( '' === $url || false !== strpbrk( $url, ';,' ) || ! $this->is_trustworthy_url( $url ) ) {
				$rejected[] = Utils::safe_strval( $endpoint['url'] );
				continue;
			}
			$entered = trim( Utils::safe_strval( $endpoint['name'] ) );
			$base    = Utils::reporting_name( sanitize_text_field( $entered ) );
			if ( '' === $base ) {
				$base = 'csp-endpoint';
			}
			$name   = $base;
			$suffix = 2;
			while ( in_array( $name, $names, true ) ) {
				$name = $base . '-' . $suffix;
				++$suffix;
			}
			if ( $name !== $entered ) {
				$renamed[] = $entered . ' → ' . $name;
			}
			$names[]     = $name;
			$sanitized[] = array(
				'url'  => $url,
				'name' => $name,
			);
		}
		if ( ! empty( $rejected ) ) {
			self::settings_message(
				'no-unsafe-inline',
				'nunil-endpoints-rejected',
				sprintf(
					// translators: %s is a list of URLs.
					esc_html__( 'Reporting endpoints not saved (only https, or http on localhost, and no ; or , in the URL): %s', 'no-unsafe-inline' ),
					esc_html( implode( ' ', $rejected ) )
				)
			);
		}
		if ( ! empty( $renamed ) ) {
			self::settings_message(
				'no-unsafe-inline',
				'nunil-endpoints-renamed',
				sprintf(
					// translators: %s is a list of names.
					esc_html__( 'Names of reporting endpoints changed (only lowercase letters, digits and _ - . *, beginning with a letter; each name only once): %s', 'no-unsafe-inline' ),
					esc_html( implode( ', ', $renamed ) )
				),
				'warning'
			);
		}
		return $sanitized;
	}

	/**
	 * Check if a URL is trustworthy.
	 *
	 * @param string $url_string The URL to check.
	 * @return bool True if the URL is trustworthy, false otherwise.
	 */
	private function is_trustworthy_url( $url_string ) {
		if ( empty( $url_string ) ) {
			return false;
		}
		$url = wp_parse_url( esc_url_raw( $url_string ) );
		if ( ! is_array( $url ) || ! isset( $url['scheme'], $url['host'] ) ) {
			return false;
		}
		$scheme = strtolower( $url['scheme'] );
		if ( 'https' === $scheme ) {
			return true;
		}
		if ( 'http' !== $scheme ) {
			return false;
		}
		// Potentially trustworthy origins (Secure Contexts): localhost, *.localhost, 127.0.0.0/8, [::1].
		$host = strtolower( trim( $url['host'], '[]' ) );
		return 'localhost' === $host
			|| '.localhost' === substr( $host, -10 )
			|| 1 === preg_match( '/^127(\.(25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])){3}$/', $host )
			|| '::1' === $host;
	}

	/**
	 * Sanitize the tools status
	 *
	 * @param array<int|string>|null $input Contains the settings.
	 * @return array<mixed>
	 */
	public function sanitize_tools( $input ) {
		$options = (array) get_option( 'no-unsafe-inline-tools' );

		$admitted_values = array( 0, 1, '0', '1', 'on' );
		$options_checked = array(
			'capture_enabled',
			'test_policy',
			'enable_protection',
		);

		// All tools are unchecked.
		if ( is_null( $input ) ) {
			foreach ( $options_checked as $option_name ) {
				$input[ $option_name ] = 0;
			}
			$new_options = array_merge( $options, $input );
			return $new_options;
		}

		foreach ( $input as $key => $value ) {
			if ( ! in_array( $key, $options_checked, true ) ) {
				unset( $input[ $key ] );
			}
		}
		foreach ( $options_checked as $option_name ) {
			if ( ! isset( $input[ $option_name ] ) ) {
				$input[ $option_name ] = 0;
			}
			if ( ! in_array( $input[ $option_name ], $admitted_values, true ) ) {
				$input[ $option_name ] = 0;
			}
			$input[ $option_name ] = ( 'on' === $input[ $option_name ] || '1' === $input[ $option_name ] || 1 === $input[ $option_name ] ) ? 1 : 0;
		}

		$new_options = array_merge( $options, $input );

		return $new_options;
	}

	/**
	 * Sanitize the base CSP rules
	 *
	 * @param array<string> $input Contains the settings.
	 * @return array<string>
	 */
	public function sanitize_base_rule( $input ) {
		return $this->sanitize_rules( $input, 'no-unsafe-inline-base-rule', '' );
	}

	/**
	 * Sanitize the base CSP rules of the admin area
	 *
	 * Sources added to the base rules only in the admin area (is_admin()), as 'unsafe-eval'
	 * for wp.template or the hosts of the previews of the block editor.
	 *
	 * @since 1.4.0
	 * @param array<string> $input Contains the settings.
	 * @return array<string>
	 */
	public function sanitize_base_rule_admin( $input ) {
		return $this->sanitize_rules( $input, \NUNIL\includes\No_Unsafe_Inline::ADMIN_BASE_RULE_OPTION, '-admin' );
	}

	/**
	 * Sanitize an option of base CSP rules
	 *
	 * @since 1.4.0
	 * @param array<string>|mixed $input       Contains the settings.
	 * @param string              $option_name The option.
	 * @param string              $suffix      Suffix of the ids of the messages ('' or '-admin').
	 * @return array<string>
	 */
	private function sanitize_rules( $input, $option_name, $suffix ) {
		$input       = is_array( $input ) ? $input : array();
		$new_input   = array();
		$options     = get_option( $option_name );
		$dropped     = array();
		$ineffective = array();
		$where       = '' === $suffix ? '' : ' (' . __( 'admin area', 'no-unsafe-inline' ) . ')';
		foreach ( $this->managed_directives as $directive ) {
			$setting_name = $directive . '_base_rule';
			if ( isset( $input[ $setting_name ] ) ) {
				$removed                    = array();
				$new_input[ $setting_name ] = Utils::sanitize_source_list( Utils::safe_strval( $input[ $setting_name ] ), $removed );
				foreach ( $removed as $source ) {
					$dropped[] = $directive . $where . ': ' . $source;
				}
				foreach ( Utils::ineffective_sources( $directive, $new_input[ $setting_name ] ) as $source ) {
					$ineffective[] = $directive . $where . ': ' . $source;
				}
			}
		}
		if ( ! empty( $dropped ) ) {
			self::settings_message(
				'no-unsafe-inline-base-rule',
				'nunil-base-rule-sources' . $suffix,
				sprintf(
					// translators: %s is a list of sources.
					esc_html__( 'Sources removed from the base rules (only visible ASCII characters, without ; and ,: hosts with letters that are not ASCII go in punycode): %s', 'no-unsafe-inline' ),
					esc_html( implode( ' | ', $dropped ) )
				),
				'warning'
			);
		}
		if ( ! empty( $ineffective ) ) {
			self::settings_message(
				'no-unsafe-inline-base-rule',
				'nunil-base-rule-ineffective' . $suffix,
				sprintf(
					// translators: %s is a list of sources.
					esc_html__( 'These sources have no effect in their directive (nonces, hashes, \'unsafe-inline\', \'unsafe-hashes\' and \'report-sample\' act only in script-src, style-src and default-src; \'unsafe-eval\', \'wasm-unsafe-eval\' and \'strict-dynamic\' only in script-src and default-src; \'none\' is ignored with other sources): %s', 'no-unsafe-inline' ),
					esc_html( implode( ' | ', $ineffective ) )
				),
				'warning'
			);
		}
		if ( is_array( $options ) ) {
			$new_input = array_merge( $options, $new_input );
		}
		return array_map(
			function ( $a ) {
				return Utils::safe_strval( $a );
			},
			$new_input
		);
	}

	/**
	 * Options block
	 */
	/**
	 * Print the fetch directives section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_directives_section(): void {
		print esc_html__( 'Select the CSP directives that you want to manage with this plugin.', 'no-unsafe-inline' );
	}

	/**
	 * Print the option to enable a  *-src directive.
	 *
	 * @param array<string> $args Function arguments.
	 * @since 1.0.0
	 * @return void
	 */
	public function print_directive_src_enabled( $args ): void {
		$option_name = $args['option_name'];
		$label       = $args['label'];
		$options     = (array) get_option( 'no-unsafe-inline' );
		$value       = isset( $options[ $option_name ] ) ? esc_attr( Utils::safe_strval( $options[ $option_name ] ) ) : 0;
		$enabled     = $value ? 'checked="checked"' : '';
		$link        = 'https://www.w3.org/TR/CSP3/#directive-' . esc_html( $label );

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[%1$s]"' .
			'name="no-unsafe-inline[%2$s]" %3$s />
			<label for="no-unsafe-inline[%4$s]">%5$s</label>',
			esc_html( $option_name ),
			esc_html( $option_name ),
			esc_html( $enabled ),
			esc_html( $option_name ),
			// translators: %s is a CSP directory link on w3.org specs for CSP3.
			sprintf( esc_html__( 'Enable managing of the %s directive.', 'no-unsafe-inline' ), '<a href="' . esc_url( $link, array( 'http', 'https' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>' )
		);
	}

	/**
	 * Print the external source mode section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_external_host_mode_section(): void {
		print esc_html__( 'Select how to identify external hosts.', 'no-unsafe-inline' );
	}

	/**
	 * Print the external host mode option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_external_host_mode_option(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['external_host_mode'] ) ? Utils::safe_strval( $options['external_host_mode'] ) : 'host';

		echo (
		'<div class="nunil-radio-div">' .
		'<label for="resource" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[external_host_mode]" id="resource" value="resource" ' );
		echo( checked( 'resource', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'resource (eg. https://www.example.org/script.js)', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .

		'<label for="sch-host" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[external_host_mode]" id="sch-host" value="sch-host" ' );
		echo( checked( 'sch-host', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'scheme-host (eg. https://www.example.org)', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .

		'<label for="host" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[external_host_mode]" id="host" value="host" ' );
		echo( checked( 'host', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'host (eg. www.example.org)', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .

		'<label for="domain" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[external_host_mode]" id="domain" value="domain" ' );
		echo( checked( 'domain', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'domain (eg *.example.org)', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .
		'</div>'
		);
	}

	/**
	 * Print the use hashes for external script session
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_ext_mode(): void {
		print esc_html__( 'Select CSP mode for selected directives.', 'no-unsafe-inline' );
	}

	/**
	 * Print the script-src_mode option
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function print_mode_for_script_src(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['script-src_mode'] ) ? $options['script-src_mode'] : 'nonce';
		echo (
		'<div class="nunil-radio-div-horiz">' .
		'<label for="script-src-nonce" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[script-src_mode]" id="script-src-nonce" value="nonce" ' );
		echo( checked( 'nonce', $value, false ) );
		echo( '/><span>' . esc_html__( 'nonce', 'no-unsafe-inline' ) . '</span></label>' );

		echo (
		'<label for="script-src-hash" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[script-src_mode]" id="script-src-hash" value="hash" ' );
		echo( checked( 'hash', $value, false ) );
		echo( '/><span>' . esc_html__( 'hash', 'no-unsafe-inline' ) . '</span></label>' );

		echo (
		'<label for="script-src-none" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[script-src_mode]" id="script-src-none" value="none" ' );
		echo( checked( 'none', $value, false ) );
		echo( '/><span>' . esc_html__( 'none', 'no-unsafe-inline' ) . '</span></label></div>' );
	}

	/**
	 * Print the style-src_mode option
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function print_mode_for_style_src(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['style-src_mode'] ) ? $options['style-src_mode'] : 'nonce';
		echo (
		'<div class="nunil-radio-div-horiz">' .
		'<label for="style-src-nonce" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[style-src_mode]" id="style-src-nonce" value="nonce" ' );
		echo( checked( 'nonce', $value, false ) );
		echo( '/><span>' . esc_html__( 'nonce', 'no-unsafe-inline' ) . '</span></label>' );

		echo (
		'<label for="style-src-none" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[style-src_mode]" id="style-src-none" value="none" ' );
		echo( checked( 'none', $value, false ) );
		echo( '/><span>' . esc_html__( 'none', 'no-unsafe-inline' ) . '</span></label></div>' );
	}

	/**
	 * Print the img-src_mode option
	 *
	 * @since 1.1.0
	 * @return void
	 * @deprecated since versione 1.1.2a
	 */
	public function print_mode_for_img_src(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['img-src_mode'] ) ? $options['img-src_mode'] : 'none';

		echo (
		'<div class="nunil-radio-div-horiz">' .
		'<label for="img-src-hash" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[img-src_mode]" id="img-src-hash" value="hash" ' );
		echo( checked( 'hash', $value, false ) );
		echo( '/><span>' . esc_html__( 'hash', 'no-unsafe-inline' ) . '</span></label>' );

		echo (
		'<label for="img-src-none" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[img-src_mode]" id="img-src-none" value="none" ' );
		echo( checked( 'none', $value, false ) );
		echo( '/><span>' . esc_html__( 'none', 'no-unsafe-inline' ) . '</span></label></div>' );
	}

	/**
	 * Print the select algos session
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_algo_in_use(): void {
		print esc_html__( 'Select algos to be used in external resource identification', 'no-unsafe-inline' );
	}

	/**
	 * Print the use Subresource Integrity session
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_use_sri_section(): void {
		printf(
		// translators: Subresource Integrity link.
			esc_html__( 'Options to use %s', 'no-unsafe-inline' ),
			'<a href="https://w3c.github.io/webappsec-subresource-integrity/" target="_blank" rel="noopener noreferrer">Subresource Integrity</a>'
		);
	}

	/**
	 * Print the inline script mode section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_inline_script_mode_section(): void {
		print esc_html__( 'Select how to identify whitelisted inline scripts.', 'no-unsafe-inline' );
	}

	/**
	 * Print the inline script mode option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_inline_script_mode_option(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['inline_scripts_mode'] ) ? Utils::safe_strval( $options['inline_scripts_mode'] ) : 'nonce';

		echo (
		'<div class="nunil-radio-div">' .
		'<label for="nonce" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[inline_scripts_mode]" id="nonce" value="nonce" ' );
		echo( checked( 'nonce', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'nonce', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .

		'<label for="sha256" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[inline_scripts_mode]" id="sha256" value="sha256" ' );
		echo( checked( 'sha256', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'sha256', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .

		'<label for="sha384" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[inline_scripts_mode]" id="sha384" value="sha384" ' );
		echo( checked( 'sha384', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'sha384', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .

		'<label for="sha512" class="nunil-l-radio">' .
		'<input type="radio" name="no-unsafe-inline[inline_scripts_mode]" id="sha512" value="sha512" ' );
		echo( checked( 'sha512', $value, false ) );
		echo( '/>' .
		'<span>' . esc_html__( 'sha512', 'no-unsafe-inline' ) . '</span>' .
		'</label>' .
		'</div>'
		);
	}

	/**
	 * Print the misc section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_misc_section(): void {
		print esc_html__( 'Misc options.', 'no-unsafe-inline' );
	}

	/**
	 * Print the fix setAttribute('style') option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_fix_setattribute_style(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['fix_setattribute_style'] ) ? $options['fix_setattribute_style'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[fix_setattribute_style]"' .
			'name="no-unsafe-inline[fix_setattribute_style]" %s />
			<label for="no-unsafe-inline[fix_setattribute_style]">%s<br>%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Globally replace Element.setAttribute() with Element.style.property = val, Element.insertAdjacentHTML(), Element.innerHTML setter, Node.appendChild(), Node.insertBefore() and override jQuery htmlPrefilter() for CSP-safe applying of inline styles.', 'no-unsafe-inline' ),
			esc_html__( 'This cannot avoid CSP errors triggered by react-dom.js using innerHTML because it\'s overrided by react itself.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print emulate_strict-dynamic option
	 *
	 * Proposed only with 'strict-dynamic': the checkbox is disabled without it.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function print_emulate_strict_dynamic(): void {
		$options        = (array) get_option( 'no-unsafe-inline' );
		$strict_dynamic = isset( $options['use_strict-dynamic'] ) && 1 === Utils::safe_intval( $options['use_strict-dynamic'] );
		$value          = $strict_dynamic && isset( $options['emulate_strict-dynamic'] ) && 1 === Utils::safe_intval( $options['emulate_strict-dynamic'] );

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[emulate_strict-dynamic]"' .
			' name="no-unsafe-inline[emulate_strict-dynamic]" %s %s />
			<label for="no-unsafe-inline[emulate_strict-dynamic]">%s<br>%s</label>',
			$value ? 'checked' : '',
			$strict_dynamic ? '' : 'disabled',
			esc_html__( 'Gives the nonce to the <script> added by other scripts with appendChild() and insertBefore(), for the browsers that support only CSP2 and ignore \'strict-dynamic\' (as Safari before 15.4). In the other browsers it changes nothing. Only with nonces for the scripts.', 'no-unsafe-inline' ),
			$strict_dynamic ? '' : esc_html__( 'Available only with \'strict-dynamic\' (Use strict-dynamic for <script>): save the settings after enabling it.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print max_response_header_size option
	 *
	 * @since 1.0.1
	 * @return void
	 */
	public function print_max_response_header_size(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = Utils::safe_intval( isset( $options['max_response_header_size'] ) ? $options['max_response_header_size'] : 8192 );

		/*
		 * The arrows of the field move by 512 bytes between 512 and 24576.
		 * A value saved outside those limits, or not a multiple of 512, is
		 * kept valid: otherwise the browser would refuse to submit the form.
		 */
		$min  = min( 512, $value );
		$max  = max( 24576, $value );
		$step = ( 0 === ( $value - $min ) % 512 ) ? 512 : 1;

		printf(
			'<input class="nunil-max-response-header-size" type="number" id="no-unsafe-inline[max_response_header_size]"' .
			' name="no-unsafe-inline[max_response_header_size]" value="%d" min="%d" max="%d" step="%d" />
			<label for="no-unsafe-inline[max_response_header_size]">%s %s</label>',
			esc_attr( strval( $value ) ),
			esc_attr( strval( $min ) ),
			esc_attr( strval( $max ) ),
			esc_attr( strval( $step ) ),
			esc_html__( 'Write here the HTTP Response Header Size Limit allowed by your server (in bytes). See: ', 'no-unsafe-inline' ),
			'<a href="https://maxchadwick.xyz/blog/http-response-header-size-limits" target="_blank" rel="noopener noreferrer">https://maxchadwick.xyz/blog/http-response-header-size-limits</a>'
		);
	}

	/**
	 * Print violation_reports_per_minute option
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function print_violation_reports_per_minute(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = Utils::safe_intval( isset( $options['violation_reports_per_minute'] ) ? $options['violation_reports_per_minute'] : \NUNIL\Nunil_Capture_CSP_Violations::DEFAULT_REPORTS_PER_MINUTE );

		printf(
			'<input class="nunil-violation-reports-per-minute" type="number" id="no-unsafe-inline[violation_reports_per_minute]"' .
			' name="no-unsafe-inline[violation_reports_per_minute]" value="%d" min="0" max="%d" step="1" />' .
			'<p class="description"><label for="no-unsafe-inline[violation_reports_per_minute]">%s</label></p>',
			esc_attr( strval( $value ) ),
			esc_attr( strval( \NUNIL\Nunil_Capture_CSP_Violations::MAX_REPORTS_PER_MINUTE ) ),
			esc_html__( 'Requests with violation reports accepted from each IP address (each /64 network for IPv6) in a minute, while the capture is enabled; 0 disables the limit. Behind a reverse proxy or a CDN all visitors share the address of the proxy: raise the limit if reports are refused.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print the Trusted Types API section info
	 *
	 * @since 1.2.6
	 * @return void
	 */
	public function print_trusted_types_api_section(): void {
		print esc_html__( 'Trusted Types API.', 'no-unsafe-inline' );
	}

	/**
	 * Print the trusted types option (trusted-type directive value)
	 *
	 * @since 1.2.6
	 * @return void
	 */
	public function print_trusted_types(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['trusted-types'] ) ? Utils::safe_strval( $options['trusted-types'] ) : '';
		$label1  = esc_html__( 'Specify here the Trusted Types policy names to be whitelisted in the trusted-types CSP directive, separated by a space. Example: "default myPolicy".', 'no-unsafe-inline' );
		$label2  = esc_html__( 'An empty directive value indicates policies may not be created, and sinks expect Trusted Type values, i.e. no DOM XSS injection sinks can be used at all.', 'no-unsafe-inline' );
		printf(
			'<div class="nunil-trusted-types-container" id="nunil-trusted-types-container">' .
			'<label for="no-unsafe-inline[trusted-types]" class="nunil-trusted-types"/>' .
			'<input type="text" id="no-unsafe-inline[trusted-types]" name="no-unsafe-inline[trusted-types]" class="nunil-trusted-types" value="%1$s"/>%2$s</label>',
			esc_html( $value ),
			esc_html( $label1 ) . '<br />' . esc_html( $label2 )
		);
		printf(
			'<input type="checkbox" id="no-unsafe-inline_trusted-types_none" class="no-unsafe-inline-trusted-type-builder" value="\'none\'"/>' .
			'<label for="no-unsafe-inline_trusted-types_none">%s</label>' .
			'<br />' .
			'<input type="checkbox" id="no-unsafe-inline_trusted-types_allow-duplicates" class="no-unsafe-inline-trusted-type-builder" value="\'allow-duplicates\'"/>' .
			'<label for="no-unsafe-inline_trusted-types_allow-duplicates">%s</label>' .
			'</div>',
			esc_html__( 'Set an empty directive value (no policies allowed). Note that \'none\' has no effect unless it is the only expression in the directive value.', 'no-unsafe-inline' ),
			esc_html__( 'Allow duplicate policy names.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print the logs section
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_logs_section(): void {
		print esc_html__( 'Plugin logs', 'no-unsafe-inline' );
	}

	/**
	 * Print the logs driver setting
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_log_driver(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = ( isset( $options['log_driver'] ) && is_string( $options['log_driver'] ) ) ? esc_attr( $options['log_driver'] ) : 'errorlog';

		$print_selected = function ( $val ) use ( $value ) {
			return $val === $value ? 'selected' : '';
		};
		printf(
			'<select name="no-unsafe-inline[log_driver]" id="no-unsafe-inline[log_driver]">' .
			'<option value="errorlog" ' . esc_html( $print_selected( 'errorlog' ) ) . '>PHP - error_log()</option>' .
			'<option value="db"' . esc_html( $print_selected( 'db' ) ) . '>Database</option>' .
			'</select>'
		);
	}

	/**
	 * Print the logs level setting
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_log_level(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = ( isset( $options['log_level'] ) && is_string( $options['log_level'] ) ) ? esc_attr( $options['log_level'] ) : 'error';

		$print_selected = function ( $val ) use ( $value ) {
			return $val === $value ? 'selected' : '';
		};
		printf(
			'<select name="no-unsafe-inline[log_level]" id="no-unsafe-inline[log_level]">' .
			'<option value="error" ' . esc_html( $print_selected( 'error' ) ) . '>Error</option>' .
			'<option value="warning"' . esc_html( $print_selected( 'warning' ) ) . '>Warning</option>' .
			'<option value="info"' . esc_html( $print_selected( 'info' ) ) . '>Info</option>' .
			'<option value="debug"' . esc_html( $print_selected( 'debug' ) ) . '>Debug</option>' .
			'</select>'
		);
	}

	/**
	 * Print the report section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_report_section(): void {
		print esc_html__( 'Violation reports options.', 'no-unsafe-inline' );
	}

	/**
	 * Print the use_reports option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_use_reports(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['use_reports'] ) ? $options['use_reports'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[use_reports]"' .
			'name="no-unsafe-inline[use_reports]" %s />
			<label for="no-unsafe-inline[use_reports]">%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Use report-to and report-uri.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print simple toggle option
	 *
	 * Without the option in the settings the toggle shows $args['default'] (0 if not given):
	 * the value the plugin uses when the option is missing (for instance admin_nonces and
	 * normalize_tokens on a site updated without their update routine), so that saving the
	 * form does not change it.
	 *
	 * @since 1.2.3
	 * @param array{option_name: string, label: string, default?: int} $args The arguments.
	 * @return void
	 */
	public function print_toggle_option( $args ): void {
		$options     = (array) get_option( 'no-unsafe-inline' );
		$option_name = $args['option_name'];
		$label       = $args['label'];

		$value = isset( $options[ $option_name ] ) ? $options[ $option_name ] : ( $args['default'] ?? 0 );

		$enabled                = $value ? 'checked' : '';
		$allowed_html_in_notice = array(
			'a'      => array(
				'href'   => array(),
				'title'  => array(),
				'target' => array(),
			),
			'br'     => array(),
			'em'     => array(),
			'strong' => array(),
		);
		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[%s]"' .
			'name="no-unsafe-inline[%s]" %s />
			<label for="no-unsafe-inline[%s]">%s</label>',
			esc_html( $option_name ),
			esc_html( $option_name ),
			esc_html( $enabled ),
			esc_html( $option_name ),
			wp_kses( $label, $allowed_html_in_notice )
		);
	}

	/**
	 * Print the group_name option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_group_name(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = ( isset( $options['group_name'] ) && is_string( $options['group_name'] ) ) ? $options['group_name'] : 'csp-endpoint';

		$in_use = isset( $options['use_reports'] ) ? $options['use_reports'] : '';

		$disabled = ( '' !== $in_use ) ? '' : 'disabled';

		printf(
			'<p>' . esc_html__( 'This is the value set for the report-to directive inside the Content-Security-Policy HTTP header.', 'no-unsafe-inline' ) . '</p>' .
			'<div class="nunil-text-field">
			<input class="nunil-text-field__input nunil-text-group" type="text" id="no-unsafe-inline[group_name]"' .
			'name="no-unsafe-inline[group_name]" value="%s" placeholder="%s" %s />
			<p class="nunil-text-field__label">%s</p>
			</div>',
			esc_html( $value ),
			'csp-endpoint',
			esc_html( $disabled ),
			esc_html__( 'CSP Reporting Endpoint Name', 'no-unsafe-inline' )
		);
		printf(
			'<p>' .
			esc_html__( 'This value will reference to all the endpoints set in the list if it is defined in the Report-To response header or will be used for the first endpoint if it is defined in the Reporting-Endpoints header field.', 'no-unsafe-inline' ) .
			'<br>' .
			esc_html__( 'Optional. If a value is not defined, will be used the token "csp-endpoint".', 'no-unsafe-inline' ) .
			'</p>'
		);
	}

	/**
	 * Print the max_age option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_max_age(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['max_age'] ) ? $options['max_age'] : 10886400;

		$in_use = isset( $options['use_reports'] ) ? $options['use_reports'] : '';

		$disabled = ( '' !== $in_use ) ? '' : 'disabled';

		printf(
			'<div class="nunil-text-field">
			<input class="nunil-text-field__input nunil-text-maxage" type="text" id="no-unsafe-inline[max_age]" ' .
			'name="no-unsafe-inline[max_age]" value="%d" placeholder="%s" %s />
			<p class="nunil-text-field__label">%s</p>
			</div>',
			esc_html( strval( Utils::safe_intval( $value ) ) ),
			'10886400',
			esc_html( $disabled ),
			esc_html__( 'Max-Age', 'no-unsafe-inline' )
		);
		printf(
			'<p>' . esc_html__( 'Required for Report-To (ignored by Reporting-Endpoints). A non-negative integer that defines the lifetime of the endpoint in seconds (how long the browser should use the endpoint and report errors to it). A value of "0" will cause the endpoint group to be removed from the user agent’s reporting cache.', 'no-unsafe-inline' ) . '</p>'
		);
	}

	/**
	 * Print the endpoints option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_endpoints(): void {
		$options   = (array) get_option( 'no-unsafe-inline' );
		$endpoints = ( isset( $options['endpoints'] ) && is_array( $options['endpoints'] ) ) ? $options['endpoints'] : array();

		$in_use = isset( $options['use_reports'] ) ? $options['use_reports'] : '';

		$disabled = ( '' !== $in_use ) ? '' : 'disabled';

		// Add new endpoint button.
		printf(
			'<div><b>' .
			esc_html__( 'Required. A list of URLs and names that specify of your report collectors.', 'no-unsafe-inline' ) .
			'</b></div>' .
			'<div>' .
			esc_html__( 'You can add multiple endpoints, but only the first one will be used for CSP violation reports if the Reporting-Endpoints header field is defined.', 'no-unsafe-inline' ) .
			'</div>'
		);
		printf(
			'<div class="nunil-new-endpoint-container">' .
			'<div class="nunil-new-endpoint-url-wrapper">' .
			'<div class="nunil-text-field">' .
			'<input class="nunil-text-field__input nunil-new-endpoint" type="text" id="no-unsafe-inline[new_endpoint]"' .
			'name="no-unsafe-inline[new_endpoint]" placeholder="%s" %s />' .
			'<p class="nunil-text-field__label">%s</p>' .
			'</div>' .
			'</div>' .
			'<div class="nunil-new-endpoint-name-wrapper">' .
			'<div class="nunil-text-field">' .
			'<input class="nunil-text-field__input nunil-new-endpoint-name" type="text" id="no-unsafe-inline[new_endpoint_name]"' .
			'name="no-unsafe-inline[new_endpoint_name]" placeholder="%s" %s />' .
			'<p class="nunil-text-field__label">%s</p>' .
			'</div>' .
			'</div>' .
			'<div class="nunil-new-endpoint-button-wrapper">' .
			'<input class="nunil-btn nunil-btn-addnew" type="button" id="no-unsafe-inline[add_new_endpoint]"' .
			'name="no-unsafe-inline[add_new_endpoint]" value="%s" %s />' .
			'</div>' .
			'</div>',
			'https://example.com/report-endpoint',
			esc_html( $disabled ),
			esc_html__( 'endpoint URL', 'no-unsafe-inline' ),
			'csp-endpoint',
			esc_html( $disabled ),
			esc_html__( 'endpoint name', 'no-unsafe-inline' ),
			esc_html__( 'Add a new endpoint', 'no-unsafe-inline' ),
			esc_html( $disabled ),
		);

		print( '<ol class="nunil-endpoints-list" id="nunil-endpoints-list">' );
		if ( count( $endpoints ) > 0 ) {
			// Add a header line.
			printf(
				'<li><span class="nunil-btn nunil-btn-endpoint-list" disabled><span class="dashicons dashicons-editor-ul"></span></span>' .
				'<span class="nunil-endpoint-string"><b>%s</b></span>' .
				'<span class="nunil-endpoint-string"><b>%s</b></span></li>',
				esc_html__( 'endpoint URL', 'no-unsafe-inline' ),
				esc_html__( 'endpoint name', 'no-unsafe-inline' )
			);
		}
		// Add a line for each url.
		foreach ( $endpoints as $index => $endpoint ) {
			if ( is_array( $endpoint ) && array_key_exists( 'url', $endpoint ) && array_key_exists( 'name', $endpoint ) ) {
				$endp_url  = Utils::safe_strval( $endpoint['url'] );
				$endp_name = Utils::safe_strval( $endpoint['name'] );
				printf(
					'<li>' .
					'<button class="nunil-btn nunil-btn-del-endpoint" ' .
					'id="no-unsafe-inline[del-endpoint][%d]" name="no-unsafe-inline[del-endpoint][%d]">' .
					'<span class="dashicons dashicons-remove"> </span></button>' .
					'<span class="nunil-endpoint-string txt-active">%s</span>' .
					'<input class="nunil-hidden-endpoint" type="hidden" id="no-unsafe-inline[endpoints][%d][url]" ' .
					'name="no-unsafe-inline[endpoints][%d][url]" value="%s" />' .
					'<span class="nunil-endpoint-string txt-active">%s</span>' .
					'<input class="nunil-hidden-endpoint" type="hidden" id="no-unsafe-inline[endpoints][%d][name]" ' .
					'name="no-unsafe-inline[endpoints][%d][name]" value="%s" />' .
					'</li>',
					esc_html( $index ),
					esc_html( $index ),
					esc_html( $endp_url ),
					esc_html( $index ),
					esc_html( $index ),
					esc_html( $endp_url ),
					esc_html( $endp_name ),
					esc_html( $index ),
					esc_html( $index ),
					esc_html( $endp_name ),
				);
			}
		}
		print( '</ol>' );
	}


	/**
	 * Print the deactivate section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_deactivate_section(): void {
		print esc_html__( 'Deactivation options.', 'no-unsafe-inline' );
	}

	/**
	 * Print the remove_tables option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_remove_tables(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['remove_tables'] ) ? $options['remove_tables'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[remove_tables]"' .
			'name="no-unsafe-inline[remove_tables]" %s />
			<label for="no-unsafe-inline[remove_tables]">%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Remove data tables from DB on single site plugin deactivation.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print the remove_tables option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_remove_options(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$value   = isset( $options['remove_options'] ) ? $options['remove_options'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline[remove_options]"' .
			'name="no-unsafe-inline[remove_options]" %s />
			<label for="no-unsafe-inline[remove_options]">%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Remove plugin options from DB on single site plugin deactivation.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Tools block
	 */
	/**
	 * Print the tools section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_tools_section(): void {
		print esc_html__( 'Manage plugin tools.', 'no-unsafe-inline' );
	}

	/**
	 * Print the capture toggle option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_capture_enabled(): void {
		$options = (array) get_option( 'no-unsafe-inline-tools' );
		$value   = isset( $options['capture_enabled'] ) ? $options['capture_enabled'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline-tools[capture_enabled]" ' .
			'name="no-unsafe-inline-tools[capture_enabled]" %s />
			<label for="no-unsafe-inline-tools[capture_enabled]">%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Enable tag capturing on this site.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print the test policy option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_test_policy(): void {
		$options = (array) get_option( 'no-unsafe-inline-tools' );
		$value   = isset( $options['test_policy'] ) ? $options['test_policy'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline-tools[test_policy]" ' .
			'name="no-unsafe-inline-tools[test_policy]" %s />
			<label for="no-unsafe-inline-tools[test_policy]">%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Test policy with Content-Security-Policy-Report-Only.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Print the test policy option
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_enable_protection(): void {
		$options = (array) get_option( 'no-unsafe-inline-tools' );
		$value   = isset( $options['enable_protection'] ) ? $options['enable_protection'] : 0;

		$enabled = $value ? 'checked' : '';

		printf(
			'<input class="nunil-ui-toggle" type="checkbox" id="no-unsafe-inline-tools[enable_protection]" ' .
			'name="no-unsafe-inline-tools[enable_protection]" %s />
			<label for="no-unsafe-inline-tools[enable_protection]">%s</label>',
			esc_html( $enabled ),
			esc_html__( 'Enable CSP protection.', 'no-unsafe-inline' )
		);
	}

	/**
	 * Base src block
	 */
	/**
	 * Print the base -src sources section info
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_base_rule_section(): void {
		print esc_html__( 'Input here the base sources allowed for each CSP -src directive and rules for document and navigation directives.', 'no-unsafe-inline' );
		echo '<br />';
		print esc_html__( 'You can populate some of these fields by ticking the checkboxes in the table at the bottom of the page.', 'no-unsafe-inline' );
		echo '<br />';
		print esc_html__( 'The second field of each directive holds the sources added only in the admin area (for example \'unsafe-eval\' for the media library, or the hosts of the previews of the editor): the table ticks there the sources seen only in admin pages.', 'no-unsafe-inline' );
	}

	/**
	 * Print the directive option.
	 *
	 * @since 1.0.0
	 * @param array<string> $args Function arguments.
	 * @return void
	 */
	public function print_base_rule( $args ): void {
		$option_name = $args['option_name'];
		$label       = $args['label'];
		$options     = (array) get_option( 'no-unsafe-inline-base-rule' );
		$value       = isset( $options[ $option_name ] ) ? esc_attr( Utils::safe_strval( $options[ $option_name ] ) ) : '';
		$admin_name  = \NUNIL\includes\No_Unsafe_Inline::ADMIN_BASE_RULE_OPTION;
		$admin       = (array) get_option( $admin_name, array() );
		$admin_value = isset( $admin[ $option_name ] ) ? Utils::safe_strval( $admin[ $option_name ] ) : '';

		printf(
			'<div class="nunil-base-rule-container">' .
			'<label for="no-unsafe-inline-base-rule[%1$s]" class="nunil-base-rule"/>' .
			'<input type="text" id="no-unsafe-inline-base-rule[%1$s]" name="no-unsafe-inline-base-rule[%1$s]" class="nunil-base-rule" value="%3$s"/>%2$s</label>' .
			'</div>',
			esc_html( $option_name ),
			esc_html( $label ),
			esc_html( $value )
		);
		// Since 1.4.0: sources added only in the admin area.
		printf(
			'<div class="nunil-base-rule-container nunil-base-rule-admin-container">' .
			'<label for="%1$s[%2$s]" class="nunil-base-rule"/>' .
			'<input type="text" id="%1$s[%2$s]" name="%1$s[%2$s]" class="nunil-base-rule nunil-base-rule-admin" value="%4$s"/>%3$s</label>' .
			'</div>',
			esc_attr( $admin_name ),
			esc_attr( $option_name ),
			esc_html__( 'Added only in the admin area.', 'no-unsafe-inline' ),
			esc_attr( $admin_value )
		);
	}


	/**
	 * Print the main tab admin options group
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function nunil_manage_options(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Get the active tab from the $_GET param.
		$default_tab = null;
		$tab         = isset( $_GET['tab'] ) ? Utils::sanitize_text( $_GET['tab'], false ) : $default_tab;

		?>
		<div class="wrap">
			<h1><?php printf( esc_html__( 'No unsafe-inline Settings', 'no-unsafe-inline' ) ); ?></h1>
			<div class="notice notice-notice">
				<p>
				<?php
				printf(
				// translators: %1$s is the opening a tag %2$s is the closing a tag.
					esc_html__( 'All the settings are described in the %1$sinline help%2$s.', 'no-unsafe-inline' ),
					'<a href="#" id="nunil-help-link">',
					'</a>'
				);
				?>
				</p>
			</div>
			<div class="wrap">
				<!-- Print the page title -->
				<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
				<!-- Here are our tabs -->
				<nav class="nav-tab-wrapper">
					<a href="?page=no-unsafe-inline" class="nav-tab
					<?php
					if ( null === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'Tools', 'no-unsafe-inline' ) ); ?></a>
					<a href="?page=no-unsafe-inline&tab=base-rule" class="nav-tab
					<?php
					if ( 'base-rule' === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'Base rules', 'no-unsafe-inline' ) ); ?></a>
					<a href="?page=no-unsafe-inline&tab=external" class="nav-tab
					<?php
					if ( 'external' === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'External whitelist', 'no-unsafe-inline' ) ); ?></a>
					<a href="?page=no-unsafe-inline&tab=inline" class="nav-tab
					<?php
					if ( 'inline' === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'Inline whitelist', 'no-unsafe-inline' ) ); ?></a>
					<a href="?page=no-unsafe-inline&tab=events" class="nav-tab
					<?php
					if ( 'events' === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'Events whitelist', 'no-unsafe-inline' ) ); ?></a>
					<a href="?page=no-unsafe-inline&tab=settings" class="nav-tab
					<?php
					if ( 'settings' === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'Settings', 'no-unsafe-inline' ) ); ?></a>
					<a href="?page=no-unsafe-inline&tab=logs" class="nav-tab
					<?php
					if ( 'logs' === $tab ) :
						?>
						nav-tab-active<?php endif; ?>">
						<?php printf( esc_html__( 'Logs', 'no-unsafe-inline' ) ); ?></a>
				</nav>

				<div class="tab-content">
					<?php
					switch ( $tab ) :
						case 'settings':
							self::print_options_page();
							break;
						case 'base-rule':
							self::print_base_rule_page();
							break;
						case 'external':
							self::print_external_page();
							break;
						case 'inline':
							self::print_inline_page();
							break;
						case 'events':
							self::print_events_page();
							break;
						case 'logs':
							self::print_logs_page();
							break;
						default:
							self::print_tools_page();
							break;
					endswitch;
					?>
				</div>
			</div>
		</div>
			<?php
	}

	/**
	 * Save screen options.
	 *
	 * @param boolean $status false by default, return this to not save options.
	 * @param string  $option The option name, a key in user_meta.
	 * @param mixed   $value  The option value for user_meta.
	 * @return mixed
	 */
	public function save_screen_options( $status, $option, $value ) {
		$this_page = isset( $_REQUEST['page'] ) ? Utils::sanitize_text( $_REQUEST['page'], false ) : '';
		switch ( $this_page ) {
			case 'no-unsafe-inline':
				return $value;
		}
		return $status;
	}
	/**
	 * Renders the options page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_options_page(): void {
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-admin-options.php';
	}

	/**
	 * Renders the tools page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_tools_page(): void {
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-tools.php';
	}

	/**
	 * Renders the base rules page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_base_rule_page(): void {
		require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-base-rule-list.php';
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-base-rule.php';
	}

	/**
	 * Renders the external page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_external_page(): void {
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-whitelist-tables.php';
	}

	/**
	 * Renders the inline scripts page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_inline_page(): void {
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-whitelist-tables.php';
	}

	/**
	 * Renders the events scripts page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_events_page(): void {
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-whitelist-tables.php';
	}

	/**
	 * Renders the logs table page
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function print_logs_page(): void {
		$options      = (array) get_option( 'no-unsafe-inline', array() );
		$enabled_logs = isset( $options['log_driver'] ) && is_string( $options['log_driver'] ) && 'db' === $options['log_driver'];
		if ( ! $enabled_logs ) {
			$message = esc_html__( 'You are using a logger that does not support the Log viewer (supported: Database)', 'no-unsafe-inline' );
		}
		require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-admin-logs-table.php';
		require_once plugin_dir_path( __FILE__ ) . 'partials/no-unsafe-inline-logs.php';
	}

	/**
	 * Show the admin notices
	 *
	 * Gets the transient of the current user (Utils::message_transient()) which is an
	 * array with the type as key and a message as value
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function show_admin_notice(): void {
		$notice = get_transient( Utils::message_transient() );

		if ( $notice && is_array( $notice ) ) {
			$type    = $notice['type'];
			$message = Utils::sanitize_text( $notice['message'], false );

			$allowed_html_in_notice = array(
				'br'     => array(),
				'i'      => array(),
				'b'      => array(),
				'strong' => array(),
				'em'     => array(),
			);

			if ( 'warning' === $type ) {
				printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', wp_kses( $message, $allowed_html_in_notice ) );
			} elseif ( 'error' === $type ) {
				printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', wp_kses( $message, $allowed_html_in_notice ) );
			} else {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', wp_kses( $message, $allowed_html_in_notice ) );
			}

			delete_transient( Utils::message_transient() );
		}
	}

	/**
	 * Warns, in the page of the plugin, when nonces are used with a page cache
	 *
	 * A cached page keeps the nonces of the request that created it: they no longer match
	 * the policy header of a new response (scripts and styles blocked), or, if the header is
	 * cached too, all visitors receive the same nonce, which can be known in advance. Many
	 * page caches also serve the cached pages without the policy header: with hashes the
	 * policy is put in the page too (Nunil_Page_Cache::needs_meta()).
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function show_page_cache_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'settings_page_no-unsafe-inline' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo $this->page_cache_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in page_cache_notice().
	}

	/**
	 * The notice about nonces and page caches, if needed
	 *
	 * @since 1.4.0
	 * @return string The escaped HTML of the notice, or an empty string.
	 */
	public function page_cache_notice(): string {
		$notice = '';
		$last   = \NUNIL\Nunil_Page_Cache_Check::last();
		if ( \NUNIL\Nunil_Page_Cache_Check::is_problem( $last ) && null !== $last && ! $this->is_notice_dismissed( 'page-cache-check', 'check:' . $last['time'] ) ) {
			$notice = '<div class="notice notice-error is-dismissible nunil-page-cache-check-notice"' . $this->dismiss_attributes( 'page-cache-check', 'check:' . $last['time'] ) . '><p><strong>No unsafe-inline</strong>: '
				. sprintf(
					// translators: %1$s is a date and time, %2$s is an address.
					esc_html__( 'Check of the page cache (%1$s, %2$s):', 'no-unsafe-inline' ),
					esc_html( Utils::safe_strval( wp_date( Utils::safe_strval( get_option( 'date_format' ) ) . ' ' . Utils::safe_strval( get_option( 'time_format' ) ), $last['time'] ) ) ),
					esc_html( $last['url'] )
				)
				. ' ' . \NUNIL\Nunil_Page_Cache_Check::message( $last )
				. ' ' . esc_html__( 'Run the check again from the Tools tab after changing the settings.', 'no-unsafe-inline' )
				. '</p></div>';
		}
		return $this->hashes_enabled_notice() . $notice . $this->page_cache_nonce_notice() . $this->script_delay_notice() . $this->dynamic_scripts_notice() . $this->next_requirements_notice();
	}

	/**
	 * Versions of PHP and WordPress required from the release after 1.4.x
	 *
	 * The 1.4.x releases keep PHP 7.4 and WordPress 5.9. WordPress.org offers only the
	 * stable release as an update: the sites that do not meet the new requirements see the
	 * new release as not installable, and are offered no other updates of the plugin.
	 *
	 * @since 1.4.0
	 * @var array<string, string>
	 */
	const NEXT_REQUIREMENTS = array(
		'PHP'       => '8.3',
		'WordPress' => '6.4',
	);

	/**
	 * The requirements of the next release that a site does not meet
	 *
	 * @since 1.4.0
	 * @param string $php_version The version of PHP.
	 * @param string $wp_version  The version of WordPress.
	 * @return array<string, string> Name => version of the site, for the requirements not met.
	 */
	public static function unmet_next_requirements( $php_version, $wp_version ): array {
		$versions = array(
			'PHP'       => $php_version,
			'WordPress' => $wp_version,
		);
		$unmet    = array();
		foreach ( self::NEXT_REQUIREMENTS as $name => $required ) {
			// A development version (6.4-beta1) is not yet the release it precedes.
			if ( version_compare( $versions[ $name ], $required, '<' ) ) {
				$unmet[ $name ] = $versions[ $name ];
			}
		}
		return $unmet;
	}

	/**
	 * The notice about the requirements of the next release, if the site does not meet them
	 *
	 * @since 1.4.0
	 * @param string|null $php_version The version of PHP (default: the running one).
	 * @param string|null $wp_version  The version of WordPress (default: the installed one).
	 * @return string The escaped HTML of the notice, or an empty string.
	 */
	public function next_requirements_notice( $php_version = null, $wp_version = null ): string {
		$unmet = self::unmet_next_requirements(
			null === $php_version ? PHP_VERSION : $php_version,
			null === $wp_version ? Utils::safe_strval( get_bloginfo( 'version' ) ) : $wp_version
		);
		if ( array() === $unmet ) {
			return '';
		}
		// Shown again when a version changes and still does not meet the requirements.
		$signature = md5( (string) wp_json_encode( $unmet ) );
		if ( $this->is_notice_dismissed( 'next-requirements', $signature ) ) {
			return '';
		}
		$site = array();
		foreach ( $unmet as $name => $version ) {
			$site[] = $name . ' ' . $version;
		}
		return '<div class="notice notice-warning is-dismissible nunil-next-requirements-notice"' . $this->dismiss_attributes( 'next-requirements', $signature ) . '><p><strong>No unsafe-inline</strong>: '
			. sprintf(
				// translators: %1$s is a version of PHP, %2$s is a version of WordPress.
				esc_html__( 'The 1.4 releases are the last ones for PHP older than %1$s and WordPress older than %2$s. The next release will require PHP %1$s and WordPress %2$s.', 'no-unsafe-inline' ),
				esc_html( self::NEXT_REQUIREMENTS['PHP'] ),
				esc_html( self::NEXT_REQUIREMENTS['WordPress'] )
			)
			. ' ' . sprintf(
				// translators: %s is a list of versions, e.g. "PHP 8.2.10, WordPress 6.3.5".
				esc_html__( 'This site (%s) will then receive no more updates of the plugin, security fixes included: update it to keep receiving them.', 'no-unsafe-inline' ),
				esc_html( implode( ', ', $site ) )
			)
			. '</p></div>';
	}

	/**
	 * The notice about optimization plugins that delay the scripts, if needed
	 *
	 * @since 1.4.0
	 * @return string The escaped HTML of the notice, or an empty string.
	 */
	private function script_delay_notice(): string {
		$delayers = \NUNIL\Nunil_Page_Cache::script_delayers();
		if ( array() === $delayers ) {
			return '';
		}
		sort( $delayers );
		$signature = md5( (string) wp_json_encode( $delayers ) );
		if ( $this->is_notice_dismissed( 'script-delay', $signature ) ) {
			return '';
		}
		$tools  = (array) get_option( 'no-unsafe-inline-tools', array() );
		$active = ( isset( $tools['enable_protection'] ) && 1 === Utils::safe_intval( $tools['enable_protection'] ) )
			|| ( isset( $tools['test_policy'] ) && 1 === Utils::safe_intval( $tools['test_policy'] ) );

		return '<div class="notice ' . ( $active ? 'notice-error' : 'notice-warning' ) . ' is-dismissible nunil-script-delay-notice"' . $this->dismiss_attributes( 'script-delay', $signature ) . '><p><strong>No unsafe-inline</strong>: '
			. sprintf(
				// translators: %s is a list of plugins.
				esc_html__( 'These plugins delay the scripts until the first interaction of the visitor: %s.', 'no-unsafe-inline' ),
				esc_html( implode( ', ', $delayers ) )
			)
			. ' ' . esc_html__( 'Their loader runs the delayed inline scripts as blob: URLs, which the policy blocks, and the delayed external scripts lose their integrity attribute.', 'no-unsafe-inline' )
			. ' ' . esc_html__( 'In LiteSpeed Cache, set "Load JS Deferred" (Page Optimization, JS Settings) to "Deferred" or "OFF". Do not add blob: or \'strict-dynamic\' to script-src: the loader runs any delayed script found in the page, also an injected one.', 'no-unsafe-inline' )
			. '</p></div>';
	}

	/**
	 * The notice about the scripts added by scripts, after the update from 1.3.x, if needed
	 *
	 * Shown when the update found nonces for the scripts, fix_setattribute_style and no
	 * 'strict-dynamic' (see dynamic_scripts_options_on_upgrade()), while these settings stay.
	 *
	 * @since 1.4.0
	 * @return string The escaped HTML of the notice, or an empty string.
	 */
	private function dynamic_scripts_notice(): string {
		if ( 1 !== Utils::safe_intval( get_option( self::DYNAMIC_SCRIPTS_NOTICE_OPTION, 0 ) ) ) {
			return '';
		}
		$options = (array) get_option( 'no-unsafe-inline' );
		if ( ( isset( $options['use_strict-dynamic'] ) && 1 === Utils::safe_intval( $options['use_strict-dynamic'] ) ) || ! Utils::script_nonces_in_use( $options ) ) {
			return '';
		}
		if ( $this->is_notice_dismissed( 'dynamic-scripts', 'update-1.4.0' ) ) {
			return '';
		}
		return '<div class="notice notice-warning is-dismissible nunil-dynamic-scripts-notice"' . $this->dismiss_attributes( 'dynamic-scripts', 'update-1.4.0' ) . '><p><strong>No unsafe-inline</strong>: '
			. esc_html__( 'Since version 1.4.0 the scripts added by the scripts of your pages no longer receive the nonce without \'strict-dynamic\': the external ones are allowed only by the base rules of script-src, the inline ones are blocked.', 'no-unsafe-inline' )
			. ' ' . esc_html__( 'Enable "Use strict-dynamic for <script>" in the settings (and, for the browsers that do not support it, "Emulate strict-dynamic…"), or enable the test policy while capturing, visit your pages and add the hosts suggested in the Base rules tab.', 'no-unsafe-inline' )
			. '</p></div>';
	}

	/**
	 * The notice about nonces and a detected page cache, if needed
	 *
	 * @since 1.4.0
	 * @return string The escaped HTML of the notice, or an empty string.
	 */
	private function page_cache_nonce_notice(): string {
		$options = (array) get_option( 'no-unsafe-inline', array() );
		if ( ! \NUNIL\Nunil_Page_Cache::uses_nonces( $options ) ) {
			return '';
		}
		$caches = \NUNIL\Nunil_Page_Cache::detect();
		$last   = \NUNIL\Nunil_Page_Cache_Check::last();
		$found  = ( null !== $last && in_array( $last['status'], array( 'repeated_nonce', 'cached_without_policy' ), true ) ) ? $last['status'] : '';
		if ( array() === $caches && '' === $found ) {
			return '';
		}
		$signature = $this->page_cache_notice_signature( $options, $caches, $found );
		if ( $this->is_notice_dismissed( 'page-cache', $signature ) ) {
			return '';
		}
		$tools  = (array) get_option( 'no-unsafe-inline-tools', array() );
		$active = ( isset( $tools['enable_protection'] ) && 1 === Utils::safe_intval( $tools['enable_protection'] ) )
			|| ( isset( $tools['test_policy'] ) && 1 === Utils::safe_intval( $tools['test_policy'] ) );

		if ( array() !== $caches ) {
			$message = sprintf(
				// translators: %s is a list of page caches (plugins, drop-ins or hosts).
				esc_html__( 'The policy uses nonces, but this site seems to use a page cache (%s).', 'no-unsafe-inline' ),
				esc_html( implode( ', ', $caches ) )
			);
		} else {
			$message = esc_html__( 'The policy uses nonces, but the check of the page cache found a cache between the site and its visitors.', 'no-unsafe-inline' );
		}
		$message .= ' ' . esc_html__( 'A cached page keeps the nonces of the request that created it: they do not match the policy of a new response, so scripts and styles are blocked, or, if the policy is cached too, every visitor receives the same nonce, which loses its protection.', 'no-unsafe-inline' )
		. ' ' . esc_html__( 'Moreover, many page caches serve the cached pages without the policy header.', 'no-unsafe-inline' );

		$consequences = esc_html__( 'The "Use hashes" button sets hashes (sha256) for inline scripts and styles and for external scripts, with Subresource Integrity; external styles are then allowed by their host. The plugin also puts the policy in the page, with <meta http-equiv>, so that it is cached with the page. Only the public pages change: the admin area keeps nonces.', 'no-unsafe-inline' )
		. ' ' . esc_html__( 'With hashes, the styles and inline scripts added by the scripts of the page no longer receive a nonce: they are blocked, unless their content is already allowed. An external script whose file changes at the same address is blocked until its hash is computed again (Rehash).', 'no-unsafe-inline' )
		. ' ' . esc_html__( 'To keep nonces, exclude from the page cache the pages protected by the plugin, in the settings of the cache.', 'no-unsafe-inline' );

		$missing = \NUNIL\Nunil_Page_Cache::scripts_without_hash( \NUNIL\Nunil_Page_Cache::hash_mode_options( $options ) );

		$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nunil-use-hashes-form" data-nunil-missing="' . esc_attr( (string) count( $missing ) ) . '">'
			. '<input type="hidden" name="action" value="nunil_use_hashes">'
			. '<input type="hidden" name="nunil_tab" value="' . esc_attr( $this->current_tab() ) . '">'
			. wp_nonce_field( 'nunil_use_hashes', 'nunil_use_hashes_nonce', true, false )
			. get_submit_button( esc_html__( 'Use hashes', 'no-unsafe-inline' ), 'primary', 'nunil-use-hashes', false )
			. ' <a href="' . esc_url( admin_url( 'options-general.php?page=no-unsafe-inline&tab=settings' ) ) . '">' . esc_html__( 'Change the settings by hand', 'no-unsafe-inline' ) . '</a>'
			. '</form>';

		return '<div class="notice ' . ( $active ? 'notice-error' : 'notice-warning' ) . ' is-dismissible nunil-page-cache-notice"' . $this->dismiss_attributes( 'page-cache', $signature ) . '><p><strong>No unsafe-inline</strong>: ' . $message . '</p>'
			. '<p>' . $consequences . '</p>'
			. $this->scripts_without_hash_list( $missing, esc_html__( 'These whitelisted external scripts have no hash: with hashes they would be blocked. Select them in the External scripts tab and use the Rehash action:', 'no-unsafe-inline' ) )
			. '<p>' . $form . '</p></div>';
	}

	/**
	 * The notice after the "Use hashes" button
	 *
	 * @since 1.4.0
	 * @return string The escaped HTML of the notice, or an empty string.
	 */
	private function hashes_enabled_notice(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( ! isset( $_GET['nunil-hashes'] ) || '1' !== $_GET['nunil-hashes'] ) {
			return '';
		}
		$options = (array) get_option( 'no-unsafe-inline', array() );
		if ( \NUNIL\Nunil_Page_Cache::uses_nonces( $options ) ) {
			return '';
		}
		$missing = \NUNIL\Nunil_Page_Cache::scripts_without_hash( $options );
		$steps   = '<li>' . esc_html__( 'Empty the page cache, with the command of the cache plugin: the pages already cached keep the previous policy, or none.', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'Run the check of the page cache, in the Tools tab.', 'no-unsafe-inline' ) . '</li>';
		if ( array() !== $missing ) {
			$steps .= '<li>' . esc_html__( 'Use the Rehash action for the scripts without a hash listed below.', 'no-unsafe-inline' ) . '</li>';
		}
		return '<div class="notice notice-success is-dismissible nunil-hashes-enabled-notice"><p><strong>No unsafe-inline</strong>: '
			. sprintf(
				// translators: %s is an algorithm (sha256, sha384 or sha512).
				esc_html__( 'The policy now uses hashes: %s for inline scripts and styles, hashes with Subresource Integrity for external scripts; external styles are allowed by their host. To go back to nonces, change the modes in the Settings tab.', 'no-unsafe-inline' ),
				esc_html( Utils::safe_strval( $options['inline_scripts_mode'] ?? 'sha256' ) )
			)
			. '</p><ol>' . $steps . '</ol>'
			. $this->scripts_without_hash_list( $missing, esc_html__( 'These whitelisted external scripts have no hash, and they are blocked: select them in the External scripts tab and use the Rehash action:', 'no-unsafe-inline' ) )
			. '</div>';
	}

	/**
	 * A list of external scripts without hash, with links to the table of the external scripts
	 *
	 * @since 1.4.0
	 * @param array<array{ID: int, src_attrib: string}> $scripts The scripts.
	 * @param string                                    $intro   The escaped text before the list.
	 * @return string The escaped HTML, or an empty string without scripts.
	 */
	private function scripts_without_hash_list( $scripts, $intro ): string {
		if ( array() === $scripts ) {
			return '';
		}
		$max   = 10;
		$items = '';
		foreach ( array_slice( $scripts, 0, $max ) as $script ) {
			$url    = add_query_arg(
				array(
					'page' => 'no-unsafe-inline',
					'tab'  => 'external',
					's'    => rawurlencode( $script['src_attrib'] ),
				),
				admin_url( 'options-general.php' )
			);
			$items .= '<li><a href="' . esc_url( $url ) . '"><code>' . esc_html( $script['src_attrib'] ) . '</code></a></li>';
		}
		if ( count( $scripts ) > $max ) {
			$items .= '<li>' . esc_html(
				sprintf(
					// translators: %d is a number of scripts.
					_n( 'and %d more script', 'and %d more scripts', count( $scripts ) - $max, 'no-unsafe-inline' ),
					count( $scripts ) - $max
				)
			) . '</li>';
		}
		return '<p>' . $intro . '</p><ul class="nunil-scripts-without-hash">' . $items . '</ul>';
	}

	/**
	 * Name of the user option with the dismissed notices
	 *
	 * A user option: per site in a multisite network.
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const DISMISSED_NOTICES = 'nunil_dismissed_notices';

	/**
	 * Notices that can be dismissed
	 *
	 * @since 1.4.0
	 * @var array<string>
	 */
	const DISMISSIBLE_NOTICES = array( 'page-cache', 'page-cache-check', 'script-delay', 'dynamic-scripts', 'next-requirements' );

	/**
	 * The signature of the situation shown by the notice about nonces and page caches
	 *
	 * A dismissed notice appears again when the signature changes: another cache, other
	 * modes, a new check that finds the problem.
	 *
	 * @since 1.4.0
	 * @param array<mixed>  $options The options of the plugin.
	 * @param array<string> $caches  The page caches found.
	 * @param string        $check   The status of the last check, if it found the problem.
	 * @return string
	 */
	private function page_cache_notice_signature( $options, $caches, $check ): string {
		sort( $caches );
		$modes = array();
		foreach ( array( 'inline_scripts_mode', 'script-src_mode', 'style-src_mode' ) as $mode ) {
			$modes[] = Utils::safe_strval( $options[ $mode ] ?? '' );
		}
		return md5( (string) wp_json_encode( array( $caches, $modes, $check ) ) );
	}

	/**
	 * True if the current user dismissed a notice with this signature
	 *
	 * @since 1.4.0
	 * @param string $notice    The notice.
	 * @param string $signature The signature of the situation shown by the notice.
	 * @return bool
	 */
	private function is_notice_dismissed( $notice, $signature ): bool {
		$dismissed = get_user_option( self::DISMISSED_NOTICES );
		return is_array( $dismissed ) && isset( $dismissed[ $notice ] ) && $signature === $dismissed[ $notice ];
	}

	/**
	 * The attributes of a notice that the plugin remembers as dismissed
	 *
	 * @since 1.4.0
	 * @param string $notice    The notice.
	 * @param string $signature The signature of the situation shown by the notice.
	 * @return string
	 */
	private function dismiss_attributes( $notice, $signature ): string {
		return ' data-nunil-notice="' . esc_attr( $notice ) . '" data-nunil-signature="' . esc_attr( $signature ) . '" data-nunil-nonce="' . esc_attr( wp_create_nonce( 'nunil_dismiss_notice' ) ) . '"';
	}

	/**
	 * Remembers a dismissed notice, for the current user
	 * Called by ajax
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function dismiss_notice(): void {
		check_ajax_referer( 'nunil_dismiss_notice', 'nonce' );
		$this->die_if_user_cannot_manage_options();
		$notice    = isset( $_POST['notice'] ) ? sanitize_key( Utils::safe_strval( $_POST['notice'] ) ) : '';
		$signature = isset( $_POST['signature'] ) ? sanitize_text_field( Utils::safe_strval( wp_unslash( $_POST['signature'] ) ) ) : '';
		if ( ! in_array( $notice, self::DISMISSIBLE_NOTICES, true ) || '' === $signature ) {
			wp_send_json_error( null, 400 );
		}
		$this->remember_dismissed_notice( $notice, $signature );
		wp_send_json_success();
	}

	/**
	 * Stores a dismissed notice in the user option
	 *
	 * @since 1.4.0
	 * @param string $notice    The notice.
	 * @param string $signature The signature of the situation shown by the notice.
	 * @return void
	 */
	public function remember_dismissed_notice( $notice, $signature ): void {
		$dismissed = get_user_option( self::DISMISSED_NOTICES );
		if ( ! is_array( $dismissed ) ) {
			$dismissed = array();
		}
		$dismissed[ $notice ] = $signature;
		update_user_option( get_current_user_id(), self::DISMISSED_NOTICES, $dismissed );
	}

	/**
	 * The tab of the page of the plugin in the current request
	 *
	 * @since 1.4.0
	 * @return string
	 */
	private function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the tab.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( Utils::safe_strval( $_GET['tab'] ) ) : '';
		return '' === $tab ? 'settings' : $tab;
	}

	/**
	 * Sets hashes instead of nonces ("Use hashes" button of the notice about page caches)
	 * Called by admin-post.php (action nunil_use_hashes)
	 *
	 * The options pass through sanitize_options(), which enables Subresource
	 * Integrity for the scripts.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function use_hashes(): void {
		check_admin_referer( 'nunil_use_hashes', 'nunil_use_hashes_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'User is not allowed to perform this action', 'no-unsafe-inline' ), '', array( 'response' => 403 ) );
		}
		$this->apply_hash_mode();
		$tab = isset( $_POST['nunil_tab'] ) ? sanitize_key( Utils::safe_strval( $_POST['nunil_tab'] ) ) : 'settings';
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'no-unsafe-inline',
					'tab'          => '' === $tab ? 'settings' : $tab,
					'nunil-hashes' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Saves the options with hashes instead of nonces
	 *
	 * @since 1.4.0
	 * @return array<mixed> The options saved.
	 */
	public function apply_hash_mode(): array {
		$options = (array) get_option( 'no-unsafe-inline', array() );
		$new     = \NUNIL\Nunil_Page_Cache::hash_mode_options( $options );
		if ( false === has_filter( 'sanitize_option_no-unsafe-inline' ) ) {
			// The setting is registered on admin_init: sanitize here when it is not.
			$new = $this->sanitize_options( $new );
		}
		update_option( 'no-unsafe-inline', $new );
		Log::info( esc_html__( 'The policy uses hashes instead of nonces (button of the notice about page caches).', 'no-unsafe-inline' ) );
		return (array) get_option( 'no-unsafe-inline', array() );
	}

	/**
	 * Dies with 403 if the nonce of an action of the tools is not valid
	 *
	 * Until 1.3.x the request ended with "Nope! Security check failed!" and status 200.
	 *
	 * @since 1.4.0
	 * @param string $action The action of the nonce.
	 * @return void
	 */
	private function die_if_nonce_is_not_valid( $action ): void {
		if ( ! isset( $_REQUEST['nonce'] ) || ! wp_verify_nonce( sanitize_key( Utils::safe_strval( $_REQUEST['nonce'] ) ), $action ) ) {
			wp_die( esc_html__( 'Nope! Security check failed!', 'no-unsafe-inline' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Sends the result of an action of the tools
	 *
	 * JSON to the requests of the tools tab (XMLHttpRequest); the other requests go back to
	 * the page they came from, if it is a page of the site, otherwise to the tools tab
	 * (until 1.3.x a Location header with the referer as it was, and status 200).
	 *
	 * @since 1.4.0
	 * @param mixed $result The result.
	 * @return void
	 */
	private function send_tool_result( $result ): void {
		if ( ! empty( $_SERVER['HTTP_X_REQUESTED_WITH'] ) && Utils::sanitize_text( $_SERVER['HTTP_X_REQUESTED_WITH'] ) === 'xmlhttprequest' ) {
			echo wp_json_encode( $result );
			wp_die();
		}
		$referer = wp_get_referer();
		wp_safe_redirect( false !== $referer ? $referer : admin_url( 'options-general.php?page=no-unsafe-inline&tab=tools' ) );
		exit;
	}

	/**
	 * Stops an admin-ajax request if the current user cannot manage options
	 *
	 * The nonces checked by the AJAX callbacks only prove that the request
	 * comes from a page of the current user: the user's capability has to be
	 * checked too.
	 *
	 * @since 1.3.1
	 * @access private
	 * @return void
	 */
	private function die_if_user_cannot_manage_options(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'User is not allowed to perform this action', 'no-unsafe-inline' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Trigger Clustering of inline scripts
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function trigger_clustering(): void {
		$this->die_if_nonce_is_not_valid( 'nunil_trigger_clustering_nonce' );
		$this->die_if_user_cannot_manage_options();

		$obj = new \NUNIL\Nunil_Clustering();

		$result = $obj->cluster_by_dbscan();

		$this->send_tool_result( $result );
	}

	/**
	 * Removes all captured data from database
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function clean_database(): void {
		$this->die_if_nonce_is_not_valid( 'nunil_trigger_clean_database' );
		$this->die_if_user_cannot_manage_options();

		$tables = array(
			'event_handlers',
			'external_scripts',
			'inline_scripts',
			'occurences',
		);

		$result_string = '<br><b> --- ' . esc_html__( 'DELETE ALL SCRIPTS FROM DATABASE', 'no-unsafe-inline' ) . ' --- </b><br>';
		$result_string = $result_string . '<ul>';

		foreach ( $tables as $table ) {
			$delete = DB::truncate_table( $table );

			$delete_string = $delete ? esc_html__( 'succeded', 'no-unsafe-inline' ) : esc_html__( 'FAILED', 'no-unsafe-inline' );

			$result_string = $result_string . ( "<li>TRUNCATE $table: $delete_string</li>" );
			Utils::set_last_modified( $table );
		}
		$result_string = $result_string . '</ul>';

		Utils::show_message( '<strong>No unsafe-inline</strong> ' . esc_html__( 'Eliminated the content of the database at the user\'s request', 'no-unsafe-inline' ), 'success' );
		Log::info( esc_html__( 'Eliminated the content of the database at the user\'s request', 'no-unsafe-inline' ) );

		$result = array(
			'type'   => 'success',
			'report' => $result_string,
		);

		$this->send_tool_result( $result );
	}

	/**
	 * Runs the check of the page cache
	 * Called by ajax
	 *
	 * @since 1.4.0
	 * @access public
	 * @return void
	 */
	public function check_page_cache(): void {
		$this->die_if_nonce_is_not_valid( 'nunil_check_page_cache' );
		$this->die_if_user_cannot_manage_options();

		$check = \NUNIL\Nunil_Page_Cache_Check::run();

		$result_string = '<br><b> --- ' . esc_html__( 'Check of the page cache', 'no-unsafe-inline' ) . ' --- </b><br>'
			. esc_html( $check['url'] ) . '<br>'
			. \NUNIL\Nunil_Page_Cache_Check::message( $check ) . '<br>';

		Log::info( esc_html__( 'Checked the page cache at the user\'s request', 'no-unsafe-inline' ) . ': ' . $check['status'] );

		wp_send_json(
			array(
				'type'    => 'success',
				'status'  => $check['status'],
				'problem' => \NUNIL\Nunil_Page_Cache_Check::is_problem( $check ),
				'report'  => $result_string,
			)
		);
	}

	/**
	 * Adds the check of the page cache to Site Health
	 *
	 * An asynchronous test: it requests the home page three times.
	 *
	 * @since 1.4.0
	 * @param array<string, array<string, mixed>> $tests The tests of Site Health.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_site_health_tests( $tests ) {
		$tests['async']['nunil-page-cache'] = array(
			'label'             => esc_html__( 'No unsafe-inline: policy of the cached pages', 'no-unsafe-inline' ),
			'test'              => 'nunil-page-cache',
			'has_rest'          => false,
			'async_direct_test' => array( $this, 'site_health_page_cache_result' ),
		);
		return $tests;
	}

	/**
	 * Answers the asynchronous test of Site Health
	 * Called by ajax (action health-check-nunil-page-cache)
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function site_health_page_cache_ajax(): void {
		check_ajax_referer( 'health-check-site-status' );
		if ( ! current_user_can( 'view_site_health_checks' ) ) {
			wp_send_json_error();
		}
		wp_send_json_success( $this->site_health_page_cache_result() );
	}

	/**
	 * The result of the check of the page cache, for Site Health
	 *
	 * @since 1.4.0
	 * @return array<string, mixed>
	 */
	public function site_health_page_cache_result(): array {
		$check  = \NUNIL\Nunil_Page_Cache_Check::run();
		$status = 'good';
		$label  = __( 'Cached pages keep the policy of No unsafe-inline', 'no-unsafe-inline' );
		if ( \NUNIL\Nunil_Page_Cache_Check::is_problem( $check ) ) {
			$status = 'critical';
			$label  = __( 'Some visitors receive pages without the protection of No unsafe-inline', 'no-unsafe-inline' );
		} elseif ( 'failed' === $check['status'] ) {
			$status = 'recommended';
			$label  = __( 'The policy of the cached pages could not be checked', 'no-unsafe-inline' );
		} elseif ( 'inactive' === $check['status'] ) {
			$label = __( 'No unsafe-inline does not send a policy', 'no-unsafe-inline' );
		}
		return array(
			'label'       => esc_html( $label ),
			'status'      => $status,
			'badge'       => array(
				'label' => esc_html__( 'Security', 'no-unsafe-inline' ),
				'color' => 'blue',
			),
			'description' => '<p>' . \NUNIL\Nunil_Page_Cache_Check::message( $check ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'options-general.php?page=no-unsafe-inline&tab=tools' ) ) . '">' . esc_html__( 'Tools of No unsafe-inline', 'no-unsafe-inline' ) . '</a></p>',
			'test'        => 'nunil-page-cache',
		);
	}

	/**
	 * Prunes script tables
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function prune_database(): void {
		$this->die_if_nonce_is_not_valid( 'nunil_trigger_prune_database' );
		$this->die_if_user_cannot_manage_options();

		$prune = new \NUNIL\Nunil_Prune_Db();

		$result_string = '<br><b> --- ' . esc_html__( 'Pruning data from database', 'no-unsafe-inline' ) . ' --- </b><br>';
		$result_string = $result_string . $prune->delete_orphan_occurences();
		$result_string = $result_string . $prune->prune_big_clusters();
		$result_string = $result_string . $prune->prune_external_assets();
		$result_string = $result_string . $prune->prune_old_occurences();

		Utils::show_message( '<strong>No unsafe-inline</strong> ' . esc_html__( 'Pruned the database at the user\'s request', 'no-unsafe-inline' ), 'success' );
		Log::info( esc_html__( 'Pruned the database at the user\'s request', 'no-unsafe-inline' ) );

		$result = array(
			'type'   => 'success',
			'report' => $result_string,
		);

		$this->send_tool_result( $result );
	}

	/**
	 * Updates the summary table of inline scripts
	 * Called by ajax
	 *
	 * @since 1.0.0
	 * @access public
	 * @return void
	 */
	public function update_summary_tables(): void {
		$this->die_if_user_cannot_manage_options();

		$result             = array();
		$result['global']   = DB::get_database_summary_data( 'global' );
		$result['external'] = DB::get_database_summary_data( 'external_scripts' );
		$result['inline']   = DB::get_database_summary_data( 'inline_scripts' );
		$result['events']   = DB::get_database_summary_data( 'event_handlers' );

		$this->send_tool_result( $result );
	}

	/**
	 * Output the summary table of all scripts in db
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string The html of the table
	 */
	public static function output_summary_tables() {
		$result = DB::get_database_summary_data( 'global' );

		$htb = '
		<table class="rwd-table">
			<tr>
			 <th>' . esc_html__( 'Type', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Whitelist', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Num.', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Num. Clusters', 'no-unsafe-inline' ) . '</th>
			</tr>
			<tbody id="nunil_db_summary_body">';
		if ( isset( $result ) ) {
			foreach ( $result as $print ) {
				$htb = $htb . '<tr>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Type', 'no-unsafe-inline' ) . '">' . $print->type . '</td>';
				if ( '0' === $print->whitelist ) {
					$wl_text = __( 'BL', 'no-unsafe-inline' );
				} else {
					$wl_text = __( 'WL', 'no-unsafe-inline' );
				}
				$htb = $htb . '<td data-th="' . esc_attr__( 'Whitelist', 'no-unsafe-inline' ) . '">' . $wl_text . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Num.', 'no-unsafe-inline' ) . '">' . $print->num . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Num. Clusters', 'no-unsafe-inline' ) . '">' . $print->clusters . '</td>';
				$htb = $htb . '</tr>';
			}
		}
		$htb = $htb . '</tbody></table>';

		return $htb;
	}

	/**
	 * Output the summary table of external scripts
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string The html of the table
	 */
	public static function output_summary_external_table() {
		$result = DB::get_database_summary_data( 'external_scripts' );

		$htb = '
		<table class="rwd-table">
			<tr>
			 <th>' . esc_html__( 'Directive', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Tagname', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Nonceable', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Whitelist', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Num.', 'no-unsafe-inline' ) . '</th>
			</tr>
			<tbody id="nunil_external_table_summary_body">';
		if ( isset( $result ) ) {
			foreach ( $result as $print ) {
				$htb = $htb . '<tr>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Directive', 'no-unsafe-inline' ) . '">' . $print->directive . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Tagname', 'no-unsafe-inline' ) . '">' . $print->tagname . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Nonceable', 'no-unsafe-inline' ) . '">' . $print->nonceable . '</td>';
				if ( '0' === $print->whitelist ) {
					$wl_text = __( 'BL', 'no-unsafe-inline' );
				} else {
					$wl_text = __( 'WL', 'no-unsafe-inline' );
				}
				$htb = $htb . '<td data-th="' . esc_attr__( 'Whitelist', 'no-unsafe-inline' ) . '">' . $wl_text . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Num.', 'no-unsafe-inline' ) . '">' . $print->num . '</td>';
				$htb = $htb . '</tr>';
			}
		}
		$htb = $htb . '</tbody></table>';

		return $htb;
	}

	/**
	 * Output the summary table of inline scripts
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string The html of the table
	 */
	public static function output_summary_inline_table() {
		$result = DB::get_database_summary_data( 'inline_scripts' );

		$htb = '
		<table class="rwd-table">
			<tr>
			 <th>' . esc_html__( 'Directive', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Tagname', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Cluster', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Whitelist', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Num.', 'no-unsafe-inline' ) . '</th>
			</tr>
			<tbody id="nunil_inline_table_summary_body">';
		if ( isset( $result ) ) {
			foreach ( $result as $print ) {
				$htb = $htb . '<tr>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Directive', 'no-unsafe-inline' ) . '">' . $print->directive . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Tagname', 'no-unsafe-inline' ) . '">' . $print->tagname . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Cluster', 'no-unsafe-inline' ) . '">' . $print->clustername . '</td>';
				if ( '0' === $print->whitelist ) {
					$wl_text = __( 'BL', 'no-unsafe-inline' );
				} else {
					$wl_text = __( 'WL', 'no-unsafe-inline' );
				}
				$htb = $htb . '<td data-th="' . esc_attr__( 'Whitelist', 'no-unsafe-inline' ) . '">' . $wl_text . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Num.', 'no-unsafe-inline' ) . '">' . $print->num . '</td>';
				$htb = $htb . '</tr>';
			}
		}
		$htb = $htb . '</tbody></table>';

		return $htb;
	}

	/**
	 * Output the summary table of events scripts
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string The html of the table
	 */
	public static function output_summary_eventhandlers_table() {
		$result = DB::get_database_summary_data( 'event_handlers' );

		$htb = '
		<table class="rwd-table">
			<tr>
			 <th>' . esc_html__( 'Tagname', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Event Attribute', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Cluster', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Whitelist', 'no-unsafe-inline' ) . '</th>
			 <th>' . esc_html__( 'Num.', 'no-unsafe-inline' ) . '</th>
			</tr>
			<tbody id="nunil_eventhandlers_table_summary_body">';
		if ( isset( $result ) ) {
			foreach ( $result as $print ) {
				$htb = $htb . '<tr>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Tagname', 'no-unsafe-inline' ) . '">' . $print->tagname . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Event Attribute', 'no-unsafe-inline' ) . '">' . $print->event_attribute . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Cluster', 'no-unsafe-inline' ) . '">' . $print->clustername . '</td>';
				if ( '0' === $print->whitelist ) {
					$wl_text = __( 'BL', 'no-unsafe-inline' );
				} else {
					$wl_text = __( 'WL', 'no-unsafe-inline' );
				}
				$htb = $htb . '<td data-th="' . esc_attr__( 'Whitelist', 'no-unsafe-inline' ) . '">' . $wl_text . '</td>';
				$htb = $htb . '<td data-th="' . esc_attr__( 'Num.', 'no-unsafe-inline' ) . '">' . $print->num . '</td>';
				$htb = $htb . '</tr>';
			}
		}
		$htb = $htb . '</tbody></table>';

		return $htb;
	}

	/**
	 * Performs a simple test on classifier.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return void
	 */
	public function test_classifier(): void {
		$this->die_if_nonce_is_not_valid( 'nunil_test_classifier_nonce' );
		$this->die_if_user_cannot_manage_options();
		$test = new \NUNIL\Nunil_Classification();

		$result_string = $test->test_cases();
		$result        = array(
			'type'   => 'success',
			'report' => $result_string,
		);
		$this->send_tool_result( $result );
	}

	/**
	 * Action wp_ajax for fetching ajax_response (logs)
	 *
	 * @return void
	 */
	public function _ajax_fetch_logs_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'User is not allowed to perform this action', 'no-unsafe-inline' ), 403 );
		}
		require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-admin-logs-table.php';
		$wp_log_table = new \NUNIL\admin\partials\No_Unsafe_Inline_Admin_Logs_Table();
		$wp_log_table->ajax_response();
	}

	/**
	 * Action wp_ajax for fetching the first time table structure
	 *
	 * @return void
	 */
	public function _ajax_display_logs_callback() {
		check_ajax_referer( 'ajax-nunil-logs-nonce', '_ajax_nunil_logs_nonce', true );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'User is not allowed to perform this action', 'no-unsafe-inline' ), 403 );
		}
		require_once plugin_dir_path( __FILE__ ) . 'partials/class-no-unsafe-inline-admin-logs-table.php';
		$wp_log_table = new \NUNIL\admin\partials\No_Unsafe_Inline_Admin_Logs_Table();
		$wp_log_table->prepare_items();

		ob_start();
		$wp_log_table->search_box( esc_html__( 'Search Logs', 'no-unsafe-inline' ), 'message' );
		$display = ob_get_clean();

		ob_start();
		$wp_log_table->display();
		$display .= ob_get_clean();

		$encoded = wp_json_encode(
			array(
				'display' => $display,
			)
		);

		if ( false === $encoded ) {
			$code         = json_last_error();
			$string_error = esc_html__( 'JSON encoding failed in ', 'no-unsafe-inline' ) . __METHOD__ . ' - json_last_error(): ' . strval( $code );
			Log::error( $string_error );

			$encoded_error = wp_json_encode(
				array(
					'error' => $string_error,
					'code'  => $code,
				)
			);
			wp_send_json_error( $encoded_error, 500 );
		} else {
			wp_send_json_success( $encoded, 200 );
		}
	}
}
