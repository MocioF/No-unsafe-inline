<?php declare(strict_types=1);
/**
 * Names of the options under the titles of the settings page (plugin 1.4.0).
 */
final class Nunil_Option_NamesTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		global $wp_settings_fields;
		$wp_settings_fields = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function tear_down(): void {
		global $wp_settings_fields;
		$wp_settings_fields = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'front' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private function admin(): \NUNIL\admin\No_Unsafe_Inline_Admin {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	private static function title( string $field_id ): string {
		global $wp_settings_fields;
		foreach ( $wp_settings_fields['no-unsafe-inline-options'] as $fields ) {
			if ( isset( $fields[ $field_id ] ) ) {
				return $fields[ $field_id ]['title'];
			}
		}
		return '';
	}

	public function test_the_settings_page_shows_the_option_names(): void {
		$admin = $this->admin();
		$admin->register_options();
		set_current_screen( 'settings_page_no-unsafe-inline' );
		$admin->add_option_name_to_option_title();

		$this->assertStringEndsWith( '<br><code class="nunil_options_option_name">normalize_tokens</code>', self::title( 'normalize_tokens' ) );
		$this->assertStringEndsWith( '<code class="nunil_options_option_name">script-src_enabled</code>', self::title( 'script-src_enabled' ) );
	}

	public function test_other_screens_are_not_changed(): void {
		$admin = $this->admin();
		$admin->register_options();
		set_current_screen( 'dashboard' );
		$admin->add_option_name_to_option_title();

		$this->assertStringNotContainsString( 'nunil_options_option_name', self::title( 'normalize_tokens' ) );
	}
}
