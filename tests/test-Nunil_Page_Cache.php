<?php declare(strict_types=1);
/**
 * Page caches with nonces: detection and notice in the page of the plugin.
 */
final class Nunil_Page_CacheTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'active_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php' ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'no_unsafe_inline_page_caches' );
		set_current_screen( 'front' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The admin object of the plugin.
	 *
	 * @return \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private function admin() {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	/**
	 * Sets some options of the plugin.
	 *
	 * @param string               $option  The option.
	 * @param array<string, mixed> $changes The values to change.
	 * @return void
	 */
	private function set_options( string $option, array $changes ): void {
		update_option( $option, array_merge( (array) get_option( $option ), $changes ) );
	}

	/**
	 * Options with hashes everywhere.
	 *
	 * @return void
	 */
	private function use_hashes(): void {
		$this->set_options(
			'no-unsafe-inline',
			array(
				'inline_scripts_mode' => 'sha256',
				'script-src_mode'     => 'hash',
				'style-src_mode'      => 'hash',
			)
		);
	}

	public function test_no_cache_found_without_cache_plugins(): void {
		update_option( 'active_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php', 'akismet/akismet.php' ) );
		$this->assertSame( array(), \NUNIL\Nunil_Page_Cache::detect() );
	}

	public function test_active_cache_plugins_are_found_by_their_directory(): void {
		update_option( 'active_plugins', array( 'wp-super-cache/wp-cache.php', 'akismet/akismet.php', 'litespeed-cache/any-main-file.php' ) );
		$this->assertSame( array( 'WP Super Cache', 'LiteSpeed Cache' ), \NUNIL\Nunil_Page_Cache::detect() );
	}

	public function test_the_filter_adds_and_removes_caches(): void {
		update_option( 'active_plugins', array( 'wp-rocket/wp-rocket.php' ) );
		add_filter(
			'no_unsafe_inline_page_caches',
			function ( $found ) {
				$found   = array_diff( $found, array( 'WP Rocket' ) );
				$found[] = 'Varnish';
				return $found;
			}
		);
		$this->assertSame( array( 'Varnish' ), \NUNIL\Nunil_Page_Cache::detect() );
	}

	public function test_uses_nonces(): void {
		$this->assertTrue( \NUNIL\Nunil_Page_Cache::uses_nonces( (array) get_option( 'no-unsafe-inline' ) ), 'Nonces are the default' );
		$this->use_hashes();
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::uses_nonces( (array) get_option( 'no-unsafe-inline' ) ) );
		$this->set_options( 'no-unsafe-inline', array( 'style-src_mode' => 'nonce' ) );
		$this->assertTrue( \NUNIL\Nunil_Page_Cache::uses_nonces( (array) get_option( 'no-unsafe-inline' ) ) );
	}

	public function test_notice_with_nonces_and_a_cache(): void {
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$notice = $this->admin()->page_cache_notice();
		$this->assertStringContainsString( 'notice-warning', $notice );
		$this->assertStringContainsString( '(W3 Total Cache)', $notice );

		$this->set_options( 'no-unsafe-inline-tools', array( 'enable_protection' => 1 ) );
		$this->assertStringContainsString( 'notice-error', $this->admin()->page_cache_notice(), 'With the protection enabled the problem is on the site now' );
	}

	public function test_no_notice_with_hashes_or_without_cache(): void {
		// Without the notice about the requirements of the next release (PHP and WordPress of the tests).
		$notice = function (): string {
			return str_replace( $this->admin()->next_requirements_notice(), '', $this->admin()->page_cache_notice() );
		};
		$this->assertSame( '', $notice(), 'No cache' );
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$this->use_hashes();
		$this->assertSame( '', $notice(), 'Hashes' );
	}

	public function test_notice_only_in_the_page_of_the_plugin(): void {
		update_option( 'active_plugins', array( 'wp-fastest-cache/wpFastestCache.php' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		set_current_screen( 'dashboard' );
		ob_start();
		$this->admin()->show_page_cache_notice();
		$this->assertSame( '', ob_get_clean() );

		set_current_screen( 'settings_page_no-unsafe-inline' );
		ob_start();
		$this->admin()->show_page_cache_notice();
		$this->assertStringContainsString( 'WP Fastest Cache', (string) ob_get_clean() );
	}
}
