<?php declare(strict_types=1);
/**
 * script-src_mode = hash requires Subresource Integrity for scripts.
 */
final class Nunil_Sanitize_Script_Src_ModeTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Sanitizes the current options with some changes.
	 *
	 * @param array<string, mixed> $changes Changes to the options.
	 * @return array<mixed>
	 */
	private function sanitize( array $changes ): array {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$input  = array_merge( (array) get_option( 'no-unsafe-inline' ), $changes );
		return $admin->sanitize_options( $input );
	}

	public function test_hash_mode_enables_sri_for_scripts(): void {
		$options = $this->sanitize(
			array(
				'script-src_mode' => 'hash',
				'sri_script'      => 0,
			)
		);
		$this->assertSame( 1, $options['sri_script'] );
		$codes = wp_list_pluck( get_settings_errors( 'no-unsafe-inline' ), 'code' );
		$this->assertContains( 'nunil-sri-script-for-hash', $codes );
	}

	public function test_hash_mode_enables_a_hash_algorithm(): void {
		$options = $this->sanitize(
			array(
				'script-src_mode' => 'hash',
				'sri_script'      => 0,
				'sri_sha256'      => 0,
				'sri_sha384'      => 0,
				'sri_sha512'      => 0,
			)
		);
		$this->assertSame( 1, $options['sri_sha256'] );
	}

	public function test_nonce_mode_keeps_sri_setting(): void {
		$options = $this->sanitize(
			array(
				'script-src_mode' => 'nonce',
				'sri_script'      => 0,
			)
		);
		$this->assertSame( 0, $options['sri_script'] );
	}
}
