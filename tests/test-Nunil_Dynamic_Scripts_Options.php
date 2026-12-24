<?php declare(strict_types=1);
/**
 * Options of the scripts added by scripts (since 1.4.0): emulate_strict-dynamic and
 * nonce_document_write; defaults, update from 1.3.x, sanitization and notice.
 */
final class Nunil_Dynamic_Scripts_OptionsTest extends \WP_UnitTestCase {

	const ADMIN = '\NUNIL\admin\No_Unsafe_Inline_Admin';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
		$GLOBALS['wp_settings_errors'] = array();
		delete_option( 'no-unsafe-inline_dynamic_scripts_notice' );
	}

	public function tear_down(): void {
		$GLOBALS['wp_settings_errors'] = array();
		delete_option( 'no-unsafe-inline_dynamic_scripts_notice' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The admin object.
	 *
	 * @return \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private function admin() {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	public function test_defaults_of_a_new_installation(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		$this->assertSame( 1, $options['use_strict-dynamic'] );
		$this->assertSame( 0, $options['emulate_strict-dynamic'] );
		$this->assertSame( 0, $options['nonce_document_write'] );
	}

	/**
	 * Options of 1.3.x and the new options after the update.
	 *
	 * @return array<string, array{array<string, mixed>, int, int, bool}>
	 */
	public function updates(): array {
		$nonces = array(
			'fix_setattribute_style' => 1,
			'script-src_mode'        => 'nonce',
			'inline_scripts_mode'    => 'nonce',
		);
		return array(
			'nonces and strict-dynamic'      => array( $nonces + array( 'use_strict-dynamic' => 1 ), 1, 1, false ),
			'nonces without strict-dynamic'  => array( $nonces + array( 'use_strict-dynamic' => 0 ), 0, 1, true ),
			'inline nonces only'             => array(
				array(
					'fix_setattribute_style' => 1,
					'script-src_mode'        => 'hash',
					'inline_scripts_mode'    => 'nonce',
					'use_strict-dynamic'     => 1,
				),
				1,
				1,
				false,
			),
			'hashes'                         => array(
				array(
					'fix_setattribute_style' => 1,
					'script-src_mode'        => 'hash',
					'inline_scripts_mode'    => 'sha256',
					'use_strict-dynamic'     => 1,
				),
				0,
				0,
				false,
			),
			'without fix_setattribute_style' => array( array( 'fix_setattribute_style' => 0 ) + $nonces + array( 'use_strict-dynamic' => 0 ), 0, 0, false ),
		);
	}

	/**
	 * The behaviour of 1.3.x is kept where the new options allow it.
	 *
	 * @dataProvider updates
	 * @param array<string, mixed> $old       Options of 1.3.x.
	 * @param int                  $emulation Expected emulate_strict-dynamic.
	 * @param int                  $write     Expected nonce_document_write.
	 * @param bool                 $notice    True if the notice is expected.
	 * @return void
	 */
	public function test_update_from_1_3( array $old, int $emulation, int $write, bool $notice ): void {
		$options = call_user_func( array( self::ADMIN, 'dynamic_scripts_options_on_upgrade' ), $old );
		$this->assertSame( $emulation, $options['emulate_strict-dynamic'] );
		$this->assertSame( $write, $options['nonce_document_write'] );
		$this->assertSame( $notice, 1 === intval( get_option( 'no-unsafe-inline_dynamic_scripts_notice', 0 ) ) );
		$this->assertSame( $old['use_strict-dynamic'] ?? null, $options['use_strict-dynamic'] ?? null, 'strict-dynamic is not changed' );
	}

	public function test_options_already_set_are_kept(): void {
		$options = call_user_func(
			array( self::ADMIN, 'dynamic_scripts_options_on_upgrade' ),
			array(
				'fix_setattribute_style' => 1,
				'script-src_mode'        => 'nonce',
				'use_strict-dynamic'     => 1,
				'emulate_strict-dynamic' => 0,
				'nonce_document_write'   => 0,
			)
		);
		$this->assertSame( 0, $options['emulate_strict-dynamic'] );
		$this->assertSame( 0, $options['nonce_document_write'] );
	}

	public function test_the_update_routine_sets_them(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		unset( $options['emulate_strict-dynamic'], $options['nonce_document_write'] );
		$options['use_strict-dynamic']     = 0;
		$options['fix_setattribute_style'] = 1;
		$options['script-src_mode']        = 'nonce';
		update_option( 'no-unsafe-inline', $options );

		$this->admin()->add_new_options( '1.4.0', '1.3.1' );

		$options = (array) get_option( 'no-unsafe-inline' );
		$this->assertSame( 0, $options['emulate_strict-dynamic'] );
		$this->assertSame( 1, $options['nonce_document_write'] );
		$this->assertSame( 0, $options['use_strict-dynamic'] );
	}

	public function test_the_emulation_needs_strict_dynamic(): void {
		$input = array_merge(
			(array) get_option( 'no-unsafe-inline' ),
			array(
				'use_strict-dynamic'     => 0,
				'emulate_strict-dynamic' => 'on',
			)
		);
		$this->assertSame( 0, $this->admin()->sanitize_options( $input )['emulate_strict-dynamic'] );
		$this->assertContains( 'nunil_emulate_strict_dynamic', array_column( get_settings_errors(), 'code' ) );

		$input['use_strict-dynamic'] = 'on';
		$this->assertSame( 1, $this->admin()->sanitize_options( $input )['emulate_strict-dynamic'] );
	}

	public function test_the_notice_after_the_update(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$admin = $this->admin();
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'use_strict-dynamic' => 0, 'script-src_mode' => 'nonce' ) ) );
		$this->assertStringNotContainsString( 'nunil-dynamic-scripts-notice', $admin->page_cache_notice(), 'Not without the update' );

		update_option( 'no-unsafe-inline_dynamic_scripts_notice', 1 );
		$this->assertStringContainsString( 'nunil-dynamic-scripts-notice', $admin->page_cache_notice() );

		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'use_strict-dynamic' => 1 ) ) );
		$this->assertStringNotContainsString( 'nunil-dynamic-scripts-notice', $admin->page_cache_notice(), 'Not with strict-dynamic' );
	}
}
