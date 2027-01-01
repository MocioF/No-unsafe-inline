<?php declare(strict_types=1);
/**
 * Files of the plugin loaded for the first time after an update
 * (No_Unsafe_Inline_Admin::add_new_plugin_assets(), called by renew_plugin_assets()).
 */
final class Nunil_New_Plugin_AssetsTest extends \WP_UnitTestCase {

	/**
	 * Status code of the simulated answers.
	 *
	 * @var int
	 */
	private $status = 200;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		add_filter( 'pre_http_request', array( $this, 'answer' ) );
		$this->status = 200;
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ) );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Every file answers with the same content.
	 *
	 * @return array<mixed>
	 */
	public function answer() {
		return array(
			'headers'  => array(),
			'body'     => 'window.nunilAsset = 1;',
			'response' => array(
				'code'    => $this->status,
				'message' => 200 === $this->status ? 'OK' : 'Not Found',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Sets the options of a site with nonces, 'strict-dynamic' and, if asked, the emulation.
	 *
	 * @param int $emulate Value of emulate_strict-dynamic.
	 * @return void
	 */
	private function set_options( int $emulate ): void {
		$options                           = (array) get_option( 'no-unsafe-inline' );
		$options['inline_scripts_mode']    = 'nonce';
		$options['script-src_mode']        = 'nonce';
		$options['use_strict-dynamic']     = 1;
		$options['fix_setattribute_style'] = 1;
		$options['emulate_strict-dynamic'] = $emulate;
		update_option( 'no-unsafe-inline', $options );
	}

	/**
	 * URL of a file of the plugin, as WordPress prints it.
	 *
	 * @param string $key Key of Nunil_Lib_Db::PLUGIN_ASSETS.
	 * @param string $ver Version.
	 * @return string
	 */
	private function url( string $key, string $ver ): string {
		return plugin_dir_url( NO_UNSAFE_INLINE_PLUGIN_BASENAME ) . sprintf( \NUNIL\Nunil_Lib_Db::PLUGIN_ASSETS[ $key ][2], wp_scripts_get_suffix() ) . '?ver=' . $ver;
	}

	/**
	 * Adds the row of no-unsafe-inline-fix-style.js of an old version.
	 *
	 * @param bool $whitelisted True to whitelist it.
	 * @return void
	 */
	private function add_fix_style( bool $whitelisted ): void {
		$id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', $this->url( 'fix-style', '1.3.1' ) );
		if ( $whitelisted ) {
			\NUNIL\Nunil_Lib_Db::ext_whitelist( strval( $id ) );
		}
	}

	private function renew(): void {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$admin->renew_plugin_assets( '1.4.0', '1.3.1' );
	}

	/**
	 * Row of no-unsafe-inline-strict-dynamic.js of 1.4.0, or null.
	 *
	 * @return object|null
	 */
	private function strict_dynamic_row() {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT `whitelist`, `sha256` FROM ' . $wpdb->prefix . 'nunil_external_scripts WHERE `src_attrib` = %s',
				$this->url( 'strict-dynamic', '1.4.0' )
			)
		);
	}

	public function test_the_new_file_is_whitelisted_with_the_trust_of_the_other_scripts(): void {
		$this->set_options( 1 );
		$this->add_fix_style( true );
		$this->renew();

		$row = $this->strict_dynamic_row();
		$this->assertNotNull( $row );
		$this->assertSame( '1', $row->whitelist );
		$this->assertSame( base64_encode( hash( 'sha256', 'window.nunilAsset = 1;', true ) ), $row->sha256 );
	}

	public function test_nothing_is_added_without_the_emulation(): void {
		$this->set_options( 0 );
		$this->add_fix_style( true );
		$this->renew();
		$this->assertNull( $this->strict_dynamic_row() );
	}

	public function test_nothing_is_added_if_the_scripts_of_the_plugin_are_not_whitelisted(): void {
		$this->set_options( 1 );
		$this->add_fix_style( false );
		$this->renew();
		$this->assertNull( $this->strict_dynamic_row() );
	}

	public function test_an_existing_row_is_not_changed(): void {
		$this->set_options( 1 );
		$this->add_fix_style( true );
		\NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', $this->url( 'strict-dynamic', '1.4.0' ) );
		$this->renew();

		$row = $this->strict_dynamic_row();
		$this->assertSame( '0', $row->whitelist );
		$this->assertNull( $row->sha256 );
	}

	public function test_a_file_that_cannot_be_fetched_stays_out_of_the_whitelist(): void {
		$this->set_options( 1 );
		$this->add_fix_style( true );
		$this->status = 404;
		$this->renew();

		$row = $this->strict_dynamic_row();
		$this->assertNotNull( $row );
		$this->assertSame( '0', $row->whitelist );
	}

	public function test_the_row_is_renewed_at_the_next_update(): void {
		global $wpdb;
		$this->set_options( 1 );
		$id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', $this->url( 'strict-dynamic', '1.3.1' ) );
		\NUNIL\Nunil_Lib_Db::ext_whitelist( strval( $id ) );
		$this->renew();

		$src = $wpdb->get_var( $wpdb->prepare( 'SELECT `src_attrib` FROM ' . $wpdb->prefix . 'nunil_external_scripts WHERE `ID` = %d', $id ) );
		$this->assertSame( $this->url( 'strict-dynamic', '1.4.0' ), $src );
		$this->assertTrue( \NUNIL\Nunil_Lib_Db::is_ext_whitelisted( $id ) );
	}
}
