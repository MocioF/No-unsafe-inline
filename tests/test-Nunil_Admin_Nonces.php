<?php declare(strict_types=1);
/**
 * Nonces in the admin area (option admin_nonces, 1.4.0).
 *
 * The admin area never goes through a page cache: with admin_nonces (default 1) it uses
 * nonces also when the public pages use hashes.
 */
final class Nunil_Admin_NoncesTest extends \WP_UnitTestCase {

	const SCRIPT = 'var nunilAdminNonces = 1;';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private function admin(): \NUNIL\admin\No_Unsafe_Inline_Admin {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	/**
	 * Stores the options of the "Use hashes" button, with admin_nonces as given.
	 *
	 * @param int|null $admin_nonces The value of admin_nonces; null to remove it.
	 * @return void
	 */
	private static function use_hashes( ?int $admin_nonces ): void {
		$options = \NUNIL\Nunil_Page_Cache::hash_mode_options( (array) get_option( 'no-unsafe-inline' ) );
		if ( null === $admin_nonces ) {
			unset( $options['admin_nonces'] );
		} else {
			$options['admin_nonces'] = $admin_nonces;
		}
		update_option( 'no-unsafe-inline', $options );
	}

	public function test_default_on_activation(): void {
		$this->assertSame( 1, ( (array) get_option( 'no-unsafe-inline' ) )['admin_nonces'] );
	}

	public function test_update_from_1_3_adds_the_option_and_keeps_an_existing_value(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		unset( $options['admin_nonces'] );
		update_option( 'no-unsafe-inline', $options );
		$this->admin()->add_new_options( '1.4.0', '1.3.1' );
		$this->assertSame( 1, ( (array) get_option( 'no-unsafe-inline' ) )['admin_nonces'] );

		$options                 = (array) get_option( 'no-unsafe-inline' );
		$options['admin_nonces'] = 0;
		update_option( 'no-unsafe-inline', $options );
		$this->admin()->add_new_options( '1.4.0', '1.3.1' );
		$this->assertSame( 0, ( (array) get_option( 'no-unsafe-inline' ) )['admin_nonces'] );
	}

	public function test_sanitization(): void {
		$input                 = (array) get_option( 'no-unsafe-inline' );
		$input['admin_nonces'] = 1;
		$this->assertSame( 1, $this->admin()->sanitize_options( $input )['admin_nonces'] );
		unset( $input['admin_nonces'] );
		$this->assertSame( 0, $this->admin()->sanitize_options( $input )['admin_nonces'], 'Unchecked' );
	}

	public function test_without_protect_admin_the_stored_value_is_kept(): void {
		// The field is disabled without protect_admin, so the browser does not send it.
		$input = (array) get_option( 'no-unsafe-inline' );
		unset( $input['protect_admin'], $input['admin_nonces'] );
		$this->assertSame( 1, $this->admin()->sanitize_options( $input )['admin_nonces'], 'Stored 1' );

		$options                 = (array) get_option( 'no-unsafe-inline' );
		$options['admin_nonces'] = 0;
		update_option( 'no-unsafe-inline', $options );
		$this->assertSame( 0, $this->admin()->sanitize_options( $input )['admin_nonces'], 'Stored 0' );
	}

	public function test_the_button_use_hashes_keeps_nonces_in_admin(): void {
		$options = \NUNIL\Nunil_Page_Cache::hash_mode_options( array( 'admin_nonces' => 0 ) );
		$this->assertSame( 1, $options['admin_nonces'] );
	}

	public function test_admin_options(): void {
		$hashes = \NUNIL\Nunil_Page_Cache::hash_mode_options( (array) get_option( 'no-unsafe-inline' ) );
		$admin  = \NUNIL\includes\No_Unsafe_Inline::admin_options( $hashes );
		$this->assertSame( 'nonce', $admin['inline_scripts_mode'] );
		$this->assertSame( 'nonce', $admin['script-src_mode'] );
		$this->assertSame( 'nonce', $admin['style-src_mode'] );

		$hashes['admin_nonces'] = 0;
		$this->assertSame( $hashes, \NUNIL\includes\No_Unsafe_Inline::admin_options( $hashes ), 'Disabled' );

		unset( $hashes['admin_nonces'] );
		$this->assertSame( 'nonce', \NUNIL\includes\No_Unsafe_Inline::admin_options( $hashes )['script-src_mode'], 'Missing: default 1' );
	}

	public function test_request_options(): void {
		self::use_hashes( 1 );
		set_current_screen( 'front' );
		$this->assertSame( 'sha256', \NUNIL\includes\No_Unsafe_Inline::request_options()['inline_scripts_mode'], 'Public page' );
		set_current_screen( 'dashboard' );
		$this->assertSame( 'nonce', \NUNIL\includes\No_Unsafe_Inline::request_options()['inline_scripts_mode'], 'Admin page' );
		$this->assertStringContainsString( 'data-nunil-inline="nonce"', \NUNIL\includes\No_Unsafe_Inline::fix_style_modes() );
		$this->assertStringContainsString( 'data-nunil-script-src="nonce"', \NUNIL\includes\No_Unsafe_Inline::fix_style_modes() );
	}

	/**
	 * The page with a whitelisted inline script, processed as in the current request.
	 *
	 * @return string
	 */
	private static function processed_page(): string {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body><script>' . self::SCRIPT . '</script></body></html>' );
		$dom->get_local_csp();
		return strval( $dom->get_manipulated() );
	}

	public function test_the_inline_script_gets_the_nonce_only_in_admin(): void {
		global $wpdb;
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body><script>' . self::SCRIPT . '</script></body></html>' );
		$capture->capture_tags( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );
		$wpdb->query( "UPDATE {$wpdb->prefix}nunil_inline_scripts SET whitelist = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		wp_cache_flush();

		self::use_hashes( 1 );
		set_current_screen( 'front' );
		$this->assertDoesNotMatchRegularExpression( '/<script nonce=/', self::processed_page(), 'Public page: hash' );
		set_current_screen( 'dashboard' );
		$this->assertMatchesRegularExpression( '/<script nonce="[^"]+">' . preg_quote( self::SCRIPT, '/' ) . '/', self::processed_page(), 'Admin page: nonce' );

		self::use_hashes( 0 );
		$this->assertDoesNotMatchRegularExpression( '/<script nonce=/', self::processed_page(), 'Admin page without admin_nonces: hash' );
	}
}
