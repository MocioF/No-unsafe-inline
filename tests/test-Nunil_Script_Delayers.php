<?php declare(strict_types=1);
/**
 * Optimization plugins that delay the scripts in a way that the policy blocks.
 */
final class Nunil_Script_DelayersTest extends \WP_UnitTestCase {

	/**
	 * The admin part of the plugin.
	 *
	 * @var \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private $admin;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'active_plugins', array( 'litespeed-cache/litespeed-cache.php' ) );
		update_option( 'no-unsafe-inline', \NUNIL\Nunil_Page_Cache::hash_mode_options( (array) get_option( 'no-unsafe-inline' ) ) );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		delete_option( \NUNIL\Nunil_Page_Cache_Check::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$plugin      = new \NUNIL\includes\No_Unsafe_Inline();
		$this->admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	public function tear_down(): void {
		delete_option( 'litespeed.conf.optm-js_defer' );
		remove_all_filters( 'no_unsafe_inline_script_delayers' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	public function test_litespeed_cache_with_delayed_scripts(): void {
		update_option( 'litespeed.conf.optm-js_defer', '2' );
		$this->assertSame( array( 'LiteSpeed Cache' ), \NUNIL\Nunil_Page_Cache::script_delayers() );
	}

	public function test_litespeed_cache_with_deferred_or_without_delay(): void {
		$this->assertSame( array(), \NUNIL\Nunil_Page_Cache::script_delayers(), 'No option' );
		update_option( 'litespeed.conf.optm-js_defer', '1' );
		$this->assertSame( array(), \NUNIL\Nunil_Page_Cache::script_delayers(), 'Deferred' );
		update_option( 'litespeed.conf.optm-js_defer', '0' );
		$this->assertSame( array(), \NUNIL\Nunil_Page_Cache::script_delayers(), 'Off' );
	}

	public function test_the_option_without_the_plugin_active(): void {
		update_option( 'litespeed.conf.optm-js_defer', '2' );
		update_option( 'active_plugins', array() );
		$this->assertSame( array(), \NUNIL\Nunil_Page_Cache::script_delayers() );
	}

	public function test_the_filter(): void {
		add_filter(
			'no_unsafe_inline_script_delayers',
			function ( $found ) {
				$found[] = 'My optimizer';
				return $found;
			}
		);
		$this->assertSame( array( 'My optimizer' ), \NUNIL\Nunil_Page_Cache::script_delayers() );
	}

	public function test_the_notice(): void {
		$this->assertStringNotContainsString( 'nunil-script-delay-notice', $this->admin->page_cache_notice(), 'Not delayed' );

		update_option( 'litespeed.conf.optm-js_defer', '2' );
		$notice = $this->admin->page_cache_notice();
		$this->assertMatchesRegularExpression( '/class="notice notice-error is-dismissible nunil-script-delay-notice"/', $notice, 'Error with the protection' );
		$this->assertStringContainsString( 'LiteSpeed Cache', $notice );
		$this->assertStringContainsString( 'blob:', $notice );

		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 0, 'test_policy' => 0 ) ) );
		$this->assertMatchesRegularExpression( '/class="notice notice-warning is-dismissible nunil-script-delay-notice"/', $this->admin->page_cache_notice(), 'Warning without the protection' );
	}

	public function test_the_notice_is_dismissed_until_the_plugins_change(): void {
		update_option( 'litespeed.conf.optm-js_defer', '2' );
		$this->assertSame( 1, preg_match( '/nunil-script-delay-notice"\s+data-nunil-notice="([^"]+)" data-nunil-signature="([^"]+)"/', $this->admin->page_cache_notice(), $m ) );
		$this->admin->remember_dismissed_notice( $m[1], $m[2] );
		$this->assertStringNotContainsString( 'nunil-script-delay-notice', $this->admin->page_cache_notice(), 'Dismissed' );

		add_filter(
			'no_unsafe_inline_script_delayers',
			function ( $found ) {
				$found[] = 'My optimizer';
				return $found;
			}
		);
		$this->assertStringContainsString( 'nunil-script-delay-notice', $this->admin->page_cache_notice(), 'Another plugin' );
	}
}
