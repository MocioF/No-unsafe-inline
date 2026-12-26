<?php declare(strict_types=1);
/**
 * Dismissible notices about page caches: dismissed for a user, until the situation changes.
 */
final class Nunil_Dismiss_NoticesTest extends \WP_UnitTestCase {

	/**
	 * The admin part of the plugin.
	 *
	 * @var \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private $admin;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		delete_option( \NUNIL\Nunil_Page_Cache_Check::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$plugin      = new \NUNIL\includes\No_Unsafe_Inline();
		$this->admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	public function tear_down(): void {
		delete_option( \NUNIL\Nunil_Page_Cache_Check::OPTION );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Dismisses a notice as the button of WordPress does, with the attributes of its markup.
	 *
	 * @param string $html  The notices.
	 * @param string $class The class of the notice.
	 * @return void
	 */
	private function dismiss( string $html, string $class ): void {
		$this->assertSame( 1, preg_match( '/<div class="[^"]*\bis-dismissible\b[^"]*\b' . $class . '"\s+data-nunil-notice="([^"]+)" data-nunil-signature="([^"]+)" data-nunil-nonce="[^"]+"/', $html, $m ), 'Dismissible notice ' . $class );
		$this->admin->remember_dismissed_notice( $m[1], $m[2] );
	}

	/**
	 * Stores the result of a check.
	 *
	 * @param string $status The status.
	 * @param int    $time   The time.
	 * @return void
	 */
	private static function check( string $status, int $time ): void {
		update_option(
			\NUNIL\Nunil_Page_Cache_Check::OPTION,
			array(
				'status' => $status,
				'time'   => $time,
				'url'    => home_url( '/' ),
				'detail' => '',
			)
		);
	}

	public function test_the_notice_about_nonces_comes_back_when_the_situation_changes(): void {
		$this->dismiss( $this->admin->page_cache_notice(), 'nunil-page-cache-notice' );
		$this->assertStringNotContainsString( 'nunil-page-cache-notice', $this->admin->page_cache_notice(), 'Dismissed' );

		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php', 'wp-super-cache/wp-cache.php' ) );
		$this->assertStringContainsString( 'nunil-page-cache-notice', $this->admin->page_cache_notice(), 'Another cache' );

		$this->dismiss( $this->admin->page_cache_notice(), 'nunil-page-cache-notice' );
		self::check( 'repeated_nonce', time() );
		$this->assertStringContainsString( 'nunil-page-cache-notice', $this->admin->page_cache_notice(), 'A check found the problem' );

		$this->dismiss( $this->admin->page_cache_notice(), 'nunil-page-cache-notice' );
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'style-src_mode' => 'none' ) ) );
		$this->assertStringContainsString( 'nunil-page-cache-notice', $this->admin->page_cache_notice(), 'Other modes, still with nonces' );
	}

	public function test_dismissed_for_one_user_only(): void {
		$this->dismiss( $this->admin->page_cache_notice(), 'nunil-page-cache-notice' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'nunil-page-cache-notice', $this->admin->page_cache_notice() );
	}

	public function test_the_result_of_a_check_comes_back_with_a_new_check(): void {
		update_option( 'active_plugins', array() );
		self::check( 'cached_without_policy', 1000 );
		$this->dismiss( $this->admin->page_cache_notice(), 'nunil-page-cache-check-notice' );
		$this->assertStringNotContainsString( 'nunil-page-cache-check-notice', $this->admin->page_cache_notice() );

		self::check( 'cached_without_policy', 2000 );
		$this->assertStringContainsString( 'nunil-page-cache-check-notice', $this->admin->page_cache_notice(), 'A new check' );
	}

	public function test_the_notice_after_the_button_is_dismissible_in_the_page(): void {
		update_option( 'no-unsafe-inline', \NUNIL\Nunil_Page_Cache::hash_mode_options( (array) get_option( 'no-unsafe-inline' ) ) );
		$_GET['nunil-hashes'] = '1';
		$notice               = $this->admin->page_cache_notice();
		unset( $_GET['nunil-hashes'] );
		$this->assertMatchesRegularExpression( '/class="notice notice-success is-dismissible nunil-hashes-enabled-notice">/', $notice, 'Nothing to remember' );
	}

	public function test_unknown_notices_are_not_stored_by_the_ajax_handler(): void {
		$this->assertSame( array( 'page-cache', 'page-cache-check', 'script-delay', 'dynamic-scripts', 'next-requirements' ), \NUNIL\admin\No_Unsafe_Inline_Admin::DISMISSIBLE_NOTICES );
	}
}
