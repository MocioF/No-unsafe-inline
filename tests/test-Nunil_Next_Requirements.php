<?php declare(strict_types=1);
/**
 * Notice about the requirements of the release after 1.4.x (PHP 8.3, WordPress 6.4).
 */
final class Nunil_Next_RequirementsTest extends \WP_UnitTestCase {

	/**
	 * The admin part of the plugin.
	 *
	 * @var \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private $admin;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$plugin      = new \NUNIL\includes\No_Unsafe_Inline();
		$this->admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	public function test_unmet_requirements(): void {
		$admin = \NUNIL\admin\No_Unsafe_Inline_Admin::class;
		$this->assertSame( array(), $admin::unmet_next_requirements( '8.3.0', '6.4' ) );
		$this->assertSame( array(), $admin::unmet_next_requirements( '8.5.1', '7.2.1' ) );
		$this->assertSame( array( 'PHP' => '8.2.29' ), $admin::unmet_next_requirements( '8.2.29', '7.0' ) );
		$this->assertSame( array( 'WordPress' => '6.3.5' ), $admin::unmet_next_requirements( '8.4.1', '6.3.5' ) );
		$this->assertSame(
			array(
				'PHP'       => '7.4.33',
				'WordPress' => '5.9.10',
			),
			$admin::unmet_next_requirements( '7.4.33', '5.9.10' )
		);
		$this->assertSame( array( 'WordPress' => '6.4-beta1' ), $admin::unmet_next_requirements( '8.3.0', '6.4-beta1' ), 'Development version before the release' );
	}

	public function test_the_notice(): void {
		$this->assertSame( '', $this->admin->next_requirements_notice( '8.3.1', '6.9' ) );
		$notice = $this->admin->next_requirements_notice( '8.2.10', '6.3.5' );
		$this->assertStringContainsString( 'class="notice notice-warning is-dismissible nunil-next-requirements-notice"', $notice );
		$this->assertStringContainsString( 'PHP 8.2.10, WordPress 6.3.5', $notice );
		$this->assertStringContainsString( 'PHP 8.3 and WordPress 6.4', $notice );
	}

	public function test_the_notice_in_the_page_of_the_plugin(): void {
		$expected = array() !== \NUNIL\admin\No_Unsafe_Inline_Admin::unmet_next_requirements( PHP_VERSION, strval( get_bloginfo( 'version' ) ) );
		$this->assertSame( $expected, false !== strpos( $this->admin->page_cache_notice(), 'nunil-next-requirements-notice' ) );
	}

	public function test_the_notice_is_dismissed_until_the_versions_change(): void {
		$this->assertSame( 1, preg_match( '/nunil-next-requirements-notice"\s+data-nunil-notice="([^"]+)" data-nunil-signature="([^"]+)"/', $this->admin->next_requirements_notice( '8.2.10', '6.9' ), $m ) );
		$this->assertSame( 'next-requirements', $m[1] );
		$this->admin->remember_dismissed_notice( $m[1], $m[2] );
		$this->assertSame( '', $this->admin->next_requirements_notice( '8.2.10', '6.9' ), 'Dismissed' );
		$this->assertStringContainsString( 'PHP 8.2.11', $this->admin->next_requirements_notice( '8.2.11', '6.9' ), 'Another version of PHP' );
	}
}
