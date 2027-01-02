<?php
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/includes
 */

namespace NUNIL\includes;

use NUNIL\Nunil_Lib_Utils as Utils;
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/includes
 * @author     Giuseppe Foti <foti.giuseppe@gmail.com>
 */
class No_Unsafe_Inline {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      No_Unsafe_Inline_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      non-empty-string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * The CSP src directive managed by this plugin
	 *
	 * @since    1.0.0
	 * @access   public
	 * @var      array<string>  $managed_directives    The CSP directives managed from this plugin
	 */
	public $managed_directives;

	/**
	 * CSP directives managed until 1.3.x and no longer emitted
	 *
	 * The prefetch-src directive has been removed from CSP3: a prefetch is allowed if any fetch directive
	 * (except the -attr ones) allows its URL, and checked against default-src otherwise.
	 *
	 * @since 1.4.0
	 * @var array<string>
	 */
	const REMOVED_DIRECTIVES = array( 'prefetch-src' );

	/**
	 * Option with the sources added to the base rules only in the admin area
	 *
	 * Same keys as no-unsafe-inline-base-rule (<directive>_base_rule).
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const ADMIN_BASE_RULE_OPTION = 'no-unsafe-inline-base-rule-admin';


	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Set the array of managed CSP -src directives
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		if ( defined( 'NO_UNSAFE_INLINE_VERSION' ) ) {
			$this->version = NO_UNSAFE_INLINE_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->plugin_name = 'no-unsafe-inline';

		$this->managed_directives = array(
			'default-src',
			'script-src',
			'style-src',
			'img-src',
			'font-src',
			'connect-src',
			'media-src',
			'object-src',
			'child-src',
			'frame-src',
			'worker-src',
			'manifest-src',
			'base-uri',
			'form-action',
			'frame-ancestors',
		);

		$this->load_dependencies();
		$this->load_logger();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - No_Unsafe_Inline_Loader. Orchestrates the hooks of the plugin.
	 * - No_Unsafe_Inline_I18n. Defines internationalization functionality.
	 * - No_Unsafe_Inline_Admin. Defines all hooks for the admin area.
	 * - No_Unsafe_Inline_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @return   void
	 */
	private function load_dependencies() {

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once plugin_dir_path( __DIR__ ) . 'includes/class-no-unsafe-inline-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once plugin_dir_path( __DIR__ ) . 'includes/class-no-unsafe-inline-i18n.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once plugin_dir_path( __DIR__ ) . 'admin/class-no-unsafe-inline-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once plugin_dir_path( __DIR__ ) . 'public/class-no-unsafe-inline-public.php';

		$this->loader = new No_Unsafe_Inline_Loader();
	}

	/**
	 * Loads the logger library.
	 * This code is taken from: https://github.com/perfectyorg/perfecty-push-wp
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function load_logger() {
		$options = (array) get_option( 'no-unsafe-inline', array() );
		$driver  = ( isset( $options['log_driver'] ) && is_string( $options['log_driver'] ) ) ? $options['log_driver'] : 'errorlog';
		$level   = ( isset( $options['log_level'] ) && is_string( $options['log_level'] ) ) ? $options['log_level'] : 'error';

		if ( 'db' === $driver ) {
			$logger = new \NUNIL\log\Nunil_Lib_Log_Db();
			$logger->delete_old_logs( 10 );
		} else {
			$logger = new \NUNIL\log\Nunil_Lib_Log_ErrorLog();
		}
		\NUNIL\Nunil_Lib_Log::init( $logger, \NUNIL\Nunil_Lib_Log::string_to_level( $level ) );
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the No_Unsafe_Inline_I18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @return void
	 */
	private function set_locale() {
		$plugin_i18n = new No_Unsafe_Inline_I18n();
		$this->loader->add_action( 'init', $plugin_i18n, 'load_plugin_textdomain' );
	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @return   void
	 */
	private function define_admin_hooks() {
		$plugin_admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( $this->get_plugin_name(), $this->get_version(), $this->get_managed_directives() );

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts', 0 );

		$this->loader->add_action( 'admin_init', $plugin_admin, 'upgrade_db', 9, 0 );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'nunil_upgrade', 10, 0 );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'refresh_outdated_muplugin', 11, 0 );

		$this->loader->add_action( 'nunil_upgrade', $plugin_admin, 'update_muplugin', 10, 2 );
		$this->loader->add_action( 'nunil_upgrade', $plugin_admin, 'add_new_options', 11, 2 );
		$this->loader->add_action( 'nunil_upgrade', $plugin_admin, 'renew_plugin_assets', 12, 2 );
		$this->loader->add_action( 'nunil_upgrade', $plugin_admin, 'delete_old_occurences', 13, 2 );
		$this->loader->add_action( 'nunil_upgrade', $plugin_admin, 'alter_database', 14, 2 );

		$this->loader->add_action( 'admin_menu', $plugin_admin, 'nunil_admin_options_submenu' );

		$this->loader->add_action( 'admin_notices', $plugin_admin, 'show_admin_notice' );
		$this->loader->add_action( 'admin_notices', $plugin_admin, 'show_page_cache_notice' );

		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_options' );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_tools_status' );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_base_rule' );
		$this->loader->add_action( 'in_admin_header', $plugin_admin, 'add_option_name_to_option_title', 99 );

		$this->loader->add_action( 'wp_ajax_nunil_update_summary_tables', $plugin_admin, 'update_summary_tables' );

		$this->loader->add_action( 'wp_ajax_nunil_trigger_clustering', $plugin_admin, 'trigger_clustering' );
		$this->loader->add_action( 'wp_ajax_nunil_clean_database', $plugin_admin, 'clean_database' );
		$this->loader->add_action( 'wp_ajax_nunil_prune_database', $plugin_admin, 'prune_database' );
		$this->loader->add_action( 'wp_ajax_nunil_check_page_cache', $plugin_admin, 'check_page_cache' );
		$this->loader->add_action( 'admin_post_nunil_use_hashes', $plugin_admin, 'use_hashes' );
		$this->loader->add_action( 'wp_ajax_nunil_dismiss_notice', $plugin_admin, 'dismiss_notice' );
		$this->loader->add_action( 'wp_ajax_health-check-nunil-page-cache', $plugin_admin, 'site_health_page_cache_ajax' );
		$this->loader->add_filter( 'site_status_tests', $plugin_admin, 'add_site_health_tests' );
		$this->loader->add_action( 'wp_ajax_nunil_test_classifier', $plugin_admin, 'test_classifier' );

		$this->loader->add_action( 'wp_ajax_nunil_fetch_logs', $plugin_admin, '_ajax_fetch_logs_callback' );
		$this->loader->add_action( 'wp_ajax_nunil_display_logs', $plugin_admin, '_ajax_display_logs_callback' );

		$this->loader->add_filter( 'plugin_action_links_' . NO_UNSAFE_INLINE_PLUGIN_BASENAME, $plugin_admin, 'plugin_directory_links' );
		$this->loader->add_filter( 'plugin_row_meta', $plugin_admin, 'nunil_get_extra_meta_links', 10, 2 );

		$this->loader->add_filter( 'set-screen-option', $plugin_admin, 'save_screen_options', 10, 3 );
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @return   void
	 */
	private function define_public_hooks() {
		$plugin_public = new \NUNIL\publc\No_Unsafe_Inline_Public( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts', 0 );

		// This will output CSP (and Report-To) headers.
		$this->loader->add_action( 'nunil_output_csp_headers', $plugin_public, 'output_csp_headers', 100, 1 );

		// Processing of the page on the filters of page caches, before they store it.
		$this->loader->add_action( 'init', $plugin_public, 'add_cache_processing_hooks', PHP_INT_MAX, 0 );

		// This is the main filter hook applied by the mu-plugin.
		$this->loader->add_filter( 'no_unsafe_inline_final_output', $plugin_public, 'filter_final_output', 10, 1 );

		// This injects meta http-equiv if needed for CSP.
		$this->loader->add_filter( 'no_unsafe_inline_meta_injector', $plugin_public, 'filter_manipulated', 10, 1 );

		// Register a route to capture CSP violation of some -src directives.
		$this->loader->add_action( 'rest_api_init', $plugin_public, 'register_capture_routes' );

		// Updates external_scripts entries on plugin/theme update.
		$this->loader->add_action( 'upgrader_process_complete', $plugin_public, 'update_external_script_entries', 10, 2 );
		$this->loader->add_filter( 'upgrader_pre_install', $plugin_public, 'set_info_from_upgrader_pre_install', 10, 2 );
		// Filters feedback messages displayed during the core update process. It is called 6 time during upgrade process.
		$this->loader->add_filter( 'update_feedback', $plugin_public, 'set_info_from_core_upgrader', 10, 0 );
	}

	/**
	 * Register the JavaScript for the public-facing and admin area of the site.
	 *
	 * @since    1.2.2
	 * @return void
	 */
	public function enqueue_common_scripts() {
		global $wp_scripts;
		$suffix  = wp_scripts_get_suffix();
		$options = self::request_options();
		$tools   = (array) get_option( 'no-unsafe-inline-tools' );

		/**
		 * Enqueue the script that will handle the CSP violation reports.
		 *
		 * This functionality is not implemented yet.
		 *
		 * if ( ( 1 === $tools['enable_protection'] || 1 === $tools['test_policy'] ) && 1 === $tools['capture_enabled'] ) {
		 *  wp_enqueue_script(
		 *      $this->plugin_name . '_spv_handler',
		 *      plugin_dir_url( NO_UNSAFE_INLINE_PLUGIN_BASENAME ) . "includes/js/no-unsafe-inline-spv-handler$suffix.js",
		 *      array(),
		 *      $this->version,
		 *      false
		 *  );
		 * }
		 */

		if (
			( ( 1 === $tools['enable_protection'] || 1 === $tools['test_policy'] ) && ( false === is_admin() || 1 === $options['protect_admin'] ) ) ||
			( ( 1 === $tools['capture_enabled'] ) && ( false === is_admin() || 1 === $options['capture_admin'] ) )
		) {
			if ( 1 === $options['fix_setattribute_style'] ) {
				wp_enqueue_script(
					$this->plugin_name . '_jquery-htmlprefilter-override',
					plugin_dir_url( NO_UNSAFE_INLINE_PLUGIN_BASENAME ) . "includes/js/no-unsafe-inline-prefilter-override$suffix.js",
					array( 'jquery' ),
					$this->version,
					false
				);
				wp_enqueue_script(
					$this->plugin_name . '_fix_setattribute_style',
					plugin_dir_url( NO_UNSAFE_INLINE_PLUGIN_BASENAME ) . "includes/js/no-unsafe-inline-fix-style$suffix.js",
					array(),
					$this->version,
					false
				);
				// Moving the script before every other queued script is included.
				Utils::move_array_element( $wp_scripts->queue, $this->plugin_name . '_fix_setattribute_style', 0 );
			}
			if ( self::emulates_strict_dynamic( $options ) ) {
				wp_enqueue_script(
					$this->plugin_name . '_strict_dynamic',
					plugin_dir_url( NO_UNSAFE_INLINE_PLUGIN_BASENAME ) . "includes/js/no-unsafe-inline-strict-dynamic$suffix.js",
					array(),
					$this->version,
					false
				);
				// Just after no-unsafe-inline-fix-style.js (it wraps the same methods), before every other script.
				Utils::move_array_element( $wp_scripts->queue, $this->plugin_name . '_strict_dynamic', 1 === $options['fix_setattribute_style'] ? 1 : 0 );
			}
			if ( false === has_filter( 'script_loader_tag', array( self::class, 'add_fix_style_modes' ) ) ) {
				add_filter( 'script_loader_tag', array( self::class, 'add_fix_style_modes' ), 10, 2 );
			}

			/*
			 * Until 1.3.x no-unsafe-inline-mutation-observer.js followed the changes of the
			 * inline style of the elements with a nunil-fly- class. Since 1.4.0 the injected
			 * script gives them a real inline style and removes the class: it is not needed.
			 */
		}
	}

	/**
	 * The modes of the policy, as attributes of the <script> of no-unsafe-inline-fix-style.js
	 *
	 * The script gives the nonce to the <style>, <script> and <link> added by other scripts
	 * only if the policy uses nonces for them. Until 1.3.x it guessed it from the page when it
	 * ran, at the start of <head>: one <style> without the nonce (for example not yet
	 * whitelisted) or a <link rel="canonical"> stopped the nonce for the whole page.
	 *
	 * @since 1.4.0
	 * @param array<mixed>|null $options The options of the plugin; null to read them.
	 * @return string The attributes, with a leading space.
	 */
	public static function fix_style_modes( $options = null ) {
		$options    = is_array( $options ) ? $options : self::request_options();
		$modes      = array(
			'data-nunil-inline'      => $options['inline_scripts_mode'] ?? 'nonce',
			'data-nunil-style-src'   => $options['style-src_mode'] ?? 'nonce',
			'data-nunil-script-src'  => $options['script-src_mode'] ?? 'nonce',
			// Since 1.4.0: the nonce to the <script> written with document.write() is an option.
			'data-nunil-write-nonce' => ( isset( $options['nonce_document_write'] ) && 1 === $options['nonce_document_write'] ) ? '1' : '0',
		);
		$attributes = '';
		foreach ( $modes as $name => $mode ) {
			$attributes .= ' ' . $name . '="' . esc_attr( Utils::safe_strval( $mode ) ) . '"';
		}
		return $attributes;
	}

	/**
	 * Adds the modes of the policy to the <script> of no-unsafe-inline-fix-style.js
	 *
	 * @since 1.4.0
	 * @param string $tag    The <script> tag.
	 * @param string $handle The handle of the script.
	 * @return string
	 */
	public static function add_fix_style_modes( $tag, $handle ) {
		if ( 'no-unsafe-inline_fix_setattribute_style' !== $handle && 'no-unsafe-inline_strict_dynamic' !== $handle ) {
			return $tag;
		}
		return (string) preg_replace( '/<script(?=[\s>])/', '<script' . self::fix_style_modes(), $tag, 1 );
	}

	/**
	 * The options of the plugin for the current request
	 *
	 * In the admin area (is_admin()) with the option admin_nonces (default 1) the inline
	 * scripts and styles, the external scripts and the external styles use nonces, whatever
	 * the modes for the public pages: the admin area never goes through a page cache, where
	 * nonces would be repeated, and with nonces the <style> elements that scripts add (about
	 * 86 in the admin area of WordPress 7) get the nonce from no-unsafe-inline-fix-style.js.
	 * The button "Use hashes" changes only the public pages.
	 *
	 * Used where a page is processed and its policy built; the settings and the notices about
	 * page caches read the stored options.
	 *
	 * @since 1.4.0
	 * @param array<mixed>|null $options The stored options of the plugin; null to read them.
	 * @return array<mixed>
	 */
	public static function request_options( $options = null ): array {
		$options = is_array( $options ) ? $options : (array) get_option( 'no-unsafe-inline' );
		return is_admin() ? self::admin_options( $options ) : $options;
	}

	/**
	 * The options of the plugin in the admin area
	 *
	 * @since 1.4.0
	 * @param array<mixed> $options The stored options of the plugin.
	 * @return array<mixed>
	 */
	public static function admin_options( array $options ): array {
		// Missing on a site updated to a development version, where the update does not run.
		if ( 0 === Utils::safe_intval( $options['admin_nonces'] ?? 1 ) ) {
			return $options;
		}
		$options['inline_scripts_mode'] = 'nonce';
		$options['script-src_mode']     = 'nonce';
		$options['style-src_mode']      = 'nonce';
		return $options;
	}

	/**
	 * True if no-unsafe-inline-strict-dynamic.js is loaded
	 *
	 * With the option emulate_strict-dynamic, with 'strict-dynamic' and with nonces for the
	 * scripts: in the browsers that support only CSP2 a script added by a script is allowed
	 * only by a nonce (they have no hashes for external scripts).
	 *
	 * @since 1.4.0
	 * @param array<mixed> $options The options of the plugin.
	 * @return bool
	 */
	public static function emulates_strict_dynamic( array $options ): bool {
		return isset( $options['emulate_strict-dynamic'], $options['use_strict-dynamic'] )
			&& 1 === $options['emulate_strict-dynamic']
			&& 1 === $options['use_strict-dynamic']
			&& Utils::script_nonces_in_use( $options );
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 * @return   void
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     1.0.0
	 * @return    non-empty-string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     1.0.0
	 * @return    No_Unsafe_Inline_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     1.0.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Retrieve the CSP managed -src directives.
	 *
	 * @since     1.0.0
	 * @return    array<string>    The array of CSP directives, managed by the plugin.
	 */
	public function get_managed_directives() {
		return $this->managed_directives;
	}
}
