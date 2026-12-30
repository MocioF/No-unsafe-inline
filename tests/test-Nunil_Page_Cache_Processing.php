<?php declare(strict_types=1);
/**
 * Processing of the page on the filter of a page cache, before the cache stores it.
 *
 * A page cache that stores the page in the callback of its own output buffer (W3 Total Cache)
 * opens it after the one of the mu-plugin: on shutdown the mu-plugin flushes it first, and
 * the cache stored the page before the plugin processed it.
 */
final class Nunil_Page_Cache_ProcessingTest extends \WP_UnitTestCase {

	/**
	 * The page stored by the simulated cache.
	 *
	 * @var string|null
	 */
	private $cached = null;

	/**
	 * The minified file stored by the simulated cache.
	 *
	 * @var string|null
	 */
	private $css = null;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		if ( ! function_exists( 'no_unsafe_inline_collect_output' ) ) {
			// The mu-plugin opens its own output buffer when it is loaded.
			$level = ob_get_level();
			require_once dirname( __DIR__ ) . '/mu-plugin/no-unsafe-inline-output-buffering.php';
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		update_option(
			'no-unsafe-inline',
			array_merge(
				(array) get_option( 'no-unsafe-inline' ),
				array(
					'inline_scripts_mode' => 'sha256',
					'script-src_mode'     => 'hash',
					'style-src_mode'      => 'hash',
					'sri_script'          => 1,
					'sri_sha256'          => 1,
				)
			)
		);
		\NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', 'var a = 1;', false, true );
		global $wpdb;
		$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'nunil_inline_scripts SET whitelist = 1' ); // phpcs:ignore WordPress.DB

		$GLOBALS['nunil_page_processed']        = false;
		$GLOBALS['nunil_processed_page']        = null;
		$GLOBALS['nunil_flushing_inner_levels'] = false;
		$GLOBALS['nunil_csp_meta']              = '';
		$this->cached                           = null;
		$this->css                              = null;
	}

	public function tear_down(): void {
		global $nunil_fibers;
		$nunil_fibers = array();
		remove_all_filters( 'w3tc_processed_content' );
		remove_all_filters( 'wphb_cache_content' );
		remove_all_filters( 'wpfc_buffer_callback_filter' );
		remove_all_filters( 'wpo_pre_cache_buffer' );
		remove_all_filters( 'wpsupercache_buffer' );
		remove_all_filters( 'no_unsafe_inline_processing_hooks' );
		$GLOBALS['nunil_page_processed'] = false;
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * A request with the buffer of the mu-plugin and, inside it, the one of a cache
	 * that stores the page after the filter w3tc_processed_content.
	 *
	 * @return string The page sent to the browser.
	 */
	private function request(): string {
		$level = ob_get_level();
		ob_start( 'no_unsafe_inline_mu_plugin_callback' );
		ob_start(
			function ( $buffer ) {
				$buffer       = apply_filters( 'w3tc_processed_content', $buffer );
				$this->cached = $buffer;
				return $buffer;
			}
		);
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title></head><body><script>var a = 1;</script></body></html>';
		$output = no_unsafe_inline_collect_output();
		$this->assertSame( $level, ob_get_level(), 'The levels of the mu-plugin and of the cache are closed' );
		return $output;
	}

	/**
	 * A request with the buffer of the mu-plugin and, inside it, the one of a cache like
	 * Hummingbird (Page_Cache::cache_request()): it stores its comments and the page,
	 * passed to the filter wphb_cache_content, and returns the original page.
	 *
	 * @return string The page sent to the browser.
	 */
	private function hummingbird_request(): string {
		$level = ob_get_level();
		ob_start( 'no_unsafe_inline_mu_plugin_callback' );
		ob_start(
			function ( $buffer ) {
				$content      = '<!-- This page is cached by the Hummingbird Performance plugin -->' . $buffer . '<!-- Hummingbird cache file was created in 0.1 seconds -->';
				$this->cached = apply_filters( 'wphb_cache_content', $content );
				return $buffer;
			}
		);
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title></head><body><script>var a = 1;</script></body></html>';
		$output = no_unsafe_inline_collect_output();
		$this->assertSame( $level, ob_get_level(), 'The levels of the mu-plugin and of the cache are closed' );
		return $output;
	}

	/**
	 * A request with the buffer of the mu-plugin and, inside it, the one of a cache like
	 * WP Fastest Cache (WpFastestCacheCreateCache::callback()): it applies its filter
	 * before the optimizations ('html') and just before storing the page ('cache'),
	 * stores a minified file ('css') and returns the page with a comment.
	 *
	 * @return string The page sent to the browser.
	 */
	private function wp_fastest_cache_request(): string {
		$level = ob_get_level();
		ob_start( 'no_unsafe_inline_mu_plugin_callback' );
		ob_start(
			function ( $buffer ) {
				$buffer       = (string) apply_filters( 'wpfc_buffer_callback_filter', $buffer, 'html', '/cache/all/' );
				$content      = str_replace( '<title>T</title>', '<title>T</title><link rel="stylesheet" href="/wp-content/cache/wpfc-minified/x/a.css">', $buffer );
				$this->css    = (string) apply_filters( 'wpfc_buffer_callback_filter', 'body{color:red}', 'css', '/cache/wpfc-minified/x' );
				$content      = (string) apply_filters( 'wpfc_buffer_callback_filter', $content, 'cache', '/cache/all/' );
				$this->cached = $content;
				return $content . '<!-- need to refresh to see cached version -->';
			}
		);
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title></head><body><script>var a = 1;</script></body></html>';
		$output = no_unsafe_inline_collect_output();
		$this->assertSame( $level, ob_get_level(), 'The levels of the mu-plugin and of the cache are closed' );
		return $output;
	}

	public function test_wp_fastest_cache_stores_the_page_processed_after_its_optimizations(): void {
		$this->public_part()->add_cache_processing_hooks();
		$output = $this->wp_fastest_cache_request();

		$this->assertIsString( $this->cached );
		$this->assertSame( 1, self::metas( (string) $this->cached ), 'The cached page has the policy' );
		$this->assertStringContainsString( 'wpfc-minified/x/a.css', (string) $this->cached, 'Processed after the optimizations' );
		$this->assertSame( 'body{color:red}', $this->css, 'The minified files are not processed' );
		$this->assertSame( $this->cached . '<!-- need to refresh to see cached version -->', $output, 'Processed once: the visitor receives the page of the cache' );
	}

	public function test_the_filter_with_a_context_processes_only_in_that_context(): void {
		$public = $this->public_part();
		$public->add_cache_processing_hooks();
		$page = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><script>var a = 1;</script></body></html>';

		$GLOBALS['nunil_flushing_inner_levels'] = true;
		$outside = $public->process_in_cache_hook_in_context( $page, 'cache' );
		$html    = apply_filters( 'wpfc_buffer_callback_filter', $page, 'html', '' );
		$css     = apply_filters( 'wpfc_buffer_callback_filter', 'body{color:red}', 'css', '' );
		$before  = $GLOBALS['nunil_page_processed'];
		$cache   = apply_filters( 'wpfc_buffer_callback_filter', $page, 'cache', '' );
		$GLOBALS['nunil_flushing_inner_levels'] = false;

		$this->assertSame( $page, $outside, 'Not called by the filter' );
		$this->assertSame( $page, $html, 'Not before the optimizations' );
		$this->assertSame( 'body{color:red}', $css, 'Not on the minified files' );
		$this->assertFalse( $before );
		$this->assertSame( 1, self::metas( (string) $cache ), 'Just before storing the page' );
	}

	/**
	 * A request with the buffer of the mu-plugin and, inside it, the one of WP-Optimize
	 * (WPO_Page_Optimizer::optimize() → wpo_cache()): it changes the page, applies
	 * wpo_pre_cache_buffer, adds its comment, stores the page and returns it.
	 *
	 * @return string The page sent to the browser.
	 */
	private function wp_optimize_request(): string {
		$level = ob_get_level();
		ob_start( 'no_unsafe_inline_mu_plugin_callback' );
		ob_start(
			function ( $buffer, $flags ) {
				$buffer       = str_replace( '<img src="a.png">', '<img src="a.png" width="10" height="10">', $buffer );
				$buffer       = (string) apply_filters( 'wpo_pre_cache_buffer', $buffer, $flags );
				$buffer      .= "\n<!-- Cached by WP-Optimize -->\n";
				$this->cached = $buffer;
				return $buffer;
			}
		);
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title></head><body><img src="a.png"><script>var a = 1;</script></body></html>';
		$output = no_unsafe_inline_collect_output();
		$this->assertSame( $level, ob_get_level(), 'The levels of the mu-plugin and of the cache are closed' );
		return $output;
	}

	public function test_wp_optimize_stores_and_sends_the_processed_page(): void {
		$this->public_part()->add_cache_processing_hooks();
		$output = $this->wp_optimize_request();

		$this->assertIsString( $this->cached );
		$this->assertSame( 1, self::metas( (string) $this->cached ), 'The cached page has the policy' );
		$this->assertStringContainsString( 'width="10"', (string) $this->cached, 'Processed after the optimizations' );
		$this->assertStringEndsWith( "<!-- Cached by WP-Optimize -->\n", (string) $this->cached );
		$this->assertSame( $this->cached, $output, 'Processed once: the visitor receives the page of the cache' );
	}

	/**
	 * A request with the buffer of the mu-plugin and, inside it, the one of WP Super Cache
	 * (wp_cache_ob_callback() → wp_cache_get_ob()): it adds its comment, applies
	 * wpsupercache_buffer, adds another comment, writes the page and returns it.
	 *
	 * @return string The page sent to the browser.
	 */
	private function wp_super_cache_request(): string {
		$level = ob_get_level();
		ob_start( 'no_unsafe_inline_mu_plugin_callback' );
		ob_start(
			function ( $buffer ) {
				$buffer      .= "\n<!-- Dynamic page generated in 0.100 seconds. -->";
				$buffer       = (string) apply_filters( 'wpsupercache_buffer', $buffer );
				$buffer      .= "\n<!-- Cached page generated by WP-Super-Cache -->\n";
				$this->cached = $buffer;
				return $buffer;
			}
		);
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title></head><body><script>var a = 1;</script></body></html>';
		$output = no_unsafe_inline_collect_output();
		$this->assertSame( $level, ob_get_level(), 'The levels of the mu-plugin and of the cache are closed' );
		return $output;
	}

	public function test_wp_super_cache_stores_and_sends_the_processed_page(): void {
		$this->public_part()->add_cache_processing_hooks();
		$output = $this->wp_super_cache_request();

		$this->assertIsString( $this->cached );
		$this->assertSame( 1, self::metas( (string) $this->cached ), 'The cached page has the policy' );
		$this->assertStringEndsWith( "<!-- Cached page generated by WP-Super-Cache -->\n", (string) $this->cached );
		$this->assertSame( $this->cached, $output, 'Processed once: the visitor receives the page of the cache' );
	}

	public function test_hummingbird_stores_and_sends_the_processed_page(): void {
		$this->public_part()->add_cache_processing_hooks();
		$output = $this->hummingbird_request();

		$this->assertIsString( $this->cached );
		$this->assertSame( 1, self::metas( (string) $this->cached ), 'The cached page has the policy' );
		$this->assertStringStartsWith( '<!-- This page is cached by the Hummingbird', (string) $this->cached );
		$this->assertSame( $this->cached, $output, 'The visitor who generates the page receives the processed page, not the original one returned by the cache' );
	}

	public function test_errors_are_not_displayed_while_processing_in_the_handler_of_a_cache(): void {
		// Displayed inside the output handler of the cache, an error would be its output: from PHP 8.5 a deprecation is printed in the page.
		$this->public_part()->add_cache_processing_hooks();
		$display = (string) ini_get( 'display_errors' );
		ini_set( 'display_errors', '1' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- restored below.
		$during = null;
		$spy    = function ( $html ) use ( &$during ) {
			$during = ini_get( 'display_errors' );
			return $html;
		};
		add_filter( 'no_unsafe_inline_meta_injector', $spy, 1 );
		$this->request();
		$after = ini_get( 'display_errors' );
		ini_set( 'display_errors', $display ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- the value of the test runner.
		remove_filter( 'no_unsafe_inline_meta_injector', $spy, 1 );
		$this->assertSame( '0', $during, 'Not displayed while processing' );
		$this->assertSame( '1', $after, 'Restored after' );
	}

	public function test_the_second_call_returns_the_processed_page_for_a_part_of_its_input(): void {
		$page      = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><script>var a = 1;</script></body></html>';
		$processed = no_unsafe_inline_process_page( '<!-- before -->' . $page . '<!-- after -->' );
		$this->assertSame( $processed, no_unsafe_inline_process_page( $page ), 'A part of the processed input' );
		$this->assertSame( 'other', no_unsafe_inline_process_page( 'other' ), 'Another content is returned unchanged' );
		$this->assertSame( '', no_unsafe_inline_process_page( '' ), 'An empty buffer is returned unchanged' );
	}

	/**
	 * Number of <meta> with the policy in a page.
	 *
	 * @param string $page The page.
	 * @return int
	 */
	private static function metas( string $page ): int {
		return substr_count( $page, '<meta http-equiv="Content-Security-Policy"' );
	}

	private function public_part(): \NUNIL\publc\No_Unsafe_Inline_Public {
		return new \NUNIL\publc\No_Unsafe_Inline_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
	}

	public function test_the_cache_stores_the_processed_page(): void {
		$this->public_part()->add_cache_processing_hooks();
		$output = $this->request();

		$this->assertIsString( $this->cached );
		$this->assertSame( 1, self::metas( (string) $this->cached ), 'The cached page has the policy' );
		$hash = base64_encode( hash( 'sha256', 'var a = 1;', true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringContainsString( "&#039;sha256-{$hash}&#039;", (string) $this->cached );
		$this->assertSame( $this->cached, $output, 'Processed once: the mu-plugin sends the page of the cache' );
	}

	public function test_without_the_hook_the_cache_stores_the_original_page(): void {
		// This test failed rarely in the whole suite (never alone): the message tells why.
		global $wp_filter;
		$callbacks = array();
		foreach ( isset( $wp_filter['w3tc_processed_content'] ) ? $wp_filter['w3tc_processed_content']->callbacks : array() as $priority => $list ) {
			$callbacks[] = $priority . ':' . implode( ',', array_keys( $list ) );
		}
		$levels = wp_json_encode( array_column( ob_get_status( true ), 'name' ) );
		$output = $this->request();
		$this->assertSame( 0, self::metas( (string) $this->cached ), 'Before the fix. Callbacks of w3tc_processed_content: ' . implode( ' | ', $callbacks ) . '; output buffers: ' . $levels . '; processed: ' . var_export( $GLOBALS['nunil_page_processed'], true ) );
		$this->assertSame( 1, self::metas( $output ), 'The response is processed anyway' );
	}

	public function test_the_hook_does_nothing_outside_the_flush_of_the_mu_plugin(): void {
		$page = '<!DOCTYPE html><html><head></head><body></body></html>';
		$this->assertSame( $page, $this->public_part()->process_in_cache_hook( $page ) );
		$this->assertFalse( $GLOBALS['nunil_page_processed'] );
		$this->assertSame( array( 'x' ), $this->public_part()->process_in_cache_hook( array( 'x' ) ), 'Not a page' );
	}

	public function test_the_page_is_processed_once(): void {
		$page  = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><script>var a = 1;</script></body></html>';
		$first = no_unsafe_inline_process_page( $page );
		$this->assertSame( 1, self::metas( $first ) );
		$this->assertSame( $first, no_unsafe_inline_process_page( $first ), 'The second call returns the page unchanged' );
	}

	public function test_processing_hooks_and_their_filter(): void {
		$this->assertSame(
			array(
				'w3tc_processed_content'      => 'W3 Total Cache',
				'wphb_cache_content'          => 'Hummingbird',
				'wpfc_buffer_callback_filter' => 'WP Fastest Cache',
				'wpo_pre_cache_buffer'        => 'WP-Optimize',
				'wpsupercache_buffer'         => 'WP Super Cache',
			),
			\NUNIL\Nunil_Page_Cache::processing_hooks()
		);

		add_filter(
			'no_unsafe_inline_processing_hooks',
			function ( $hooks ) {
				$hooks['my_cache_before_store'] = 'My cache';
				$hooks['']                      = 'Not a filter';
				return $hooks;
			}
		);
		$this->assertSame(
			array(
				'w3tc_processed_content'      => 'W3 Total Cache',
				'wphb_cache_content'          => 'Hummingbird',
				'wpfc_buffer_callback_filter' => 'WP Fastest Cache',
				'wpo_pre_cache_buffer'        => 'WP-Optimize',
				'wpsupercache_buffer'         => 'WP Super Cache',
				'my_cache_before_store'       => 'My cache',
			),
			\NUNIL\Nunil_Page_Cache::processing_hooks()
		);
		$this->public_part()->add_cache_processing_hooks();
		$this->assertNotFalse( has_filter( 'my_cache_before_store' ) );
	}

	public function test_an_outdated_mu_plugin_is_copied_again(): void {
		$mu_dir = ( defined( 'WPMU_PLUGIN_DIR' ) && defined( 'WPMU_PLUGIN_URL' ) ) ? WPMU_PLUGIN_DIR : trailingslashit( WP_CONTENT_DIR ) . 'mu-plugins';
		$dest   = untrailingslashit( $mu_dir ) . '/no-unsafe-inline-output-buffering.php';
		if ( ! \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_installed() ) {
			\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
		}
		$this->assertFalse( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_outdated() );

		file_put_contents( $dest, "<?php\n// An older mu-plugin.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->assertTrue( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_outdated() );

		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$admin->refresh_outdated_muplugin();
		$this->assertTrue( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_outdated(), 'Only for administrators' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$admin->refresh_outdated_muplugin();
		$this->assertFalse( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_outdated() );
		$this->assertFileEquals( NO_UNSAFE_INLINE_PLUGIN_DIR . '/mu-plugin/no-unsafe-inline-output-buffering.php', $dest );
	}
}
