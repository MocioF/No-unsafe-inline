<?php declare(strict_types=1);
/**
 * Directives removed from CSP3 (prefetch-src): not managed, not emitted, cleaned on update.
 */
final class Nunil_Removed_DirectivesTest extends \WP_UnitTestCase {

	/**
	 * The policy sent by the plugin.
	 *
	 * @var string
	 */
	private $csp = '';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'nunil_output_csp_headers_header_csp' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Options and base rule of prefetch-src as saved by 1.3.x.
	 *
	 * @return void
	 */
	private function set_prefetch_src_of_1_3(): void {
		$options                         = (array) get_option( 'no-unsafe-inline' );
		$options['prefetch-src_enabled'] = 1;
		update_option( 'no-unsafe-inline', $options );
		$base_rule                              = (array) get_option( 'no-unsafe-inline-base-rule' );
		$base_rule['prefetch-src_base_rule']    = "'self'";
		update_option( 'no-unsafe-inline-base-rule', $base_rule );
	}

	public function test_prefetch_src_is_not_managed(): void {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$this->assertNotContains( 'prefetch-src', $plugin->get_managed_directives() );
		$this->assertArrayNotHasKey( 'prefetch-src_enabled', (array) get_option( 'no-unsafe-inline' ) );
		$this->assertArrayNotHasKey( 'prefetch-src_base_rule', (array) get_option( 'no-unsafe-inline-base-rule' ) );
	}

	public function test_prefetch_src_is_not_emitted_with_the_options_of_1_3(): void {
		$this->set_prefetch_src_of_1_3();
		$tools                      = (array) get_option( 'no-unsafe-inline-tools' );
		$tools['enable_protection'] = 1;
		update_option( 'no-unsafe-inline-tools', $tools );
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);

		$public = new \NUNIL\publc\No_Unsafe_Inline_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$html   = '<!DOCTYPE html><html><head><title>T</title><link rel="prefetch" href="https://next.example.org/page.html"></head><body></body></html>';
		$public->output_csp_headers( $public->filter_final_output( $html ) );

		$this->assertStringContainsString( 'default-src', $this->csp );
		$this->assertStringNotContainsString( 'prefetch-src', $this->csp );
	}

	public function test_update_from_1_3_removes_option_and_base_rule_and_keeps_the_rows(): void {
		global $wpdb;
		$this->set_prefetch_src_of_1_3();
		$id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'prefetch-src', 'link', 'https://next.example.org/page.html' );

		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$admin->add_new_options( '1.4.0', '1.3.1' );

		$this->assertArrayNotHasKey( 'prefetch-src_enabled', (array) get_option( 'no-unsafe-inline' ) );
		$this->assertArrayNotHasKey( 'prefetch-src_base_rule', (array) get_option( 'no-unsafe-inline-base-rule' ) );
		$this->assertArrayHasKey( 'img-src_base_rule', (array) get_option( 'no-unsafe-inline-base-rule' ), 'The other base rules stay' );
		$this->assertSame( 'prefetch-src', $wpdb->get_var( $wpdb->prepare( 'SELECT directive FROM ' . $wpdb->prefix . 'nunil_external_scripts WHERE ID = %d', $id ) ) ); // phpcs:ignore WordPress.DB
	}
}
