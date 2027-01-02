<?php declare(strict_types=1);
/**
 * The routines of 1.4.0 run a second time when a site goes from 1.4.0-dev to 1.4.0
 * (version_compare( '1.4.0-dev', '1.4.0', '<' ) is true): they must change nothing but the
 * version of the plugin and the version of the assets of the plugin.
 */
final class Nunil_Upgrade_Dev_To_FinalTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private function admin(): \NUNIL\admin\No_Unsafe_Inline_Admin {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	/**
	 * The callbacks of nunil_upgrade, in the order of includes/class-no-unsafe-inline.php.
	 */
	private function upgrade( string $new_ver, string $old_ver ): void {
		$admin = $this->admin();
		$admin->update_muplugin( $new_ver, $old_ver );
		$admin->add_new_options( $new_ver, $old_ver );
		$admin->renew_plugin_assets( $new_ver, $old_ver );
		$admin->delete_old_occurences( $new_ver, $old_ver );
		$admin->alter_database( $new_ver, $old_ver );
		update_option( 'no-unsafe-inline_version', $new_ver );
	}

	/**
	 * Options and rows of the plugin, without its version and the version and hashes of its assets.
	 *
	 * @return array<string, mixed>
	 */
	private static function snapshot(): array {
		global $wpdb;
		$options = $wpdb->get_results(
			"SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'no-unsafe-inline%' AND option_name <> 'no-unsafe-inline_version' ORDER BY option_name",
			ARRAY_A
		);
		$tables  = array();
		foreach ( array( 'inline_scripts', 'event_handlers', 'external_scripts', 'occurences' ) as $table ) {
			$rows = $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'nunil_' . $table . ' ORDER BY ID', ARRAY_A );
			foreach ( $rows as &$row ) {
				unset( $row['lastseen'] );
				if ( 'external_scripts' === $table && false !== strpos( (string) $row['src_attrib'], 'no-unsafe-inline' ) ) {
					$row['src_attrib'] = preg_replace( '/\?ver=.*$/', '', (string) $row['src_attrib'] );
					unset( $row['sha256'], $row['sha384'], $row['sha512'] );
				}
			}
			$tables[ $table ] = $rows;
		}
		return array(
			'options' => $options,
			'tables'  => $tables,
		);
	}

	public function test_the_second_run_of_the_140_routines_changes_nothing(): void {
		global $wpdb;

		// A site in 1.3.1: without the options added by 1.4.0, nonces with 'strict-dynamic'.
		$options = (array) get_option( 'no-unsafe-inline' );
		foreach ( array( 'violation_reports_per_minute', 'admin_nonces', 'normalize_tokens', 'nonce_document_write', 'emulate_strict-dynamic' ) as $key ) {
			unset( $options[ $key ] );
		}
		$options['script-src_mode']        = 'nonce';
		$options['use_strict-dynamic']     = 1;
		$options['fix_setattribute_style'] = 1;
		$options['use_unsafe-hashes']      = 1;
		update_option( 'no-unsafe-inline', $options );

		$table = $wpdb->prefix . 'nunil_inline_scripts';
		$wpdb->insert( $table, array( 'directive' => 'script-src', 'tagname' => 'script', 'script' => 'var a = 1;', 'sha256' => 'a', 'nilsimsa' => str_repeat( '0', 64 ), 'clustername' => 'Cl_1', 'whitelist' => 1 ) );
		$wpdb->insert( $table, array( 'directive' => 'script-src', 'tagname' => 'v-capt', 'script' => 'x()', 'sha256' => 'b', 'nilsimsa' => str_repeat( '1', 64 ), 'clustername' => 'Cl_1', 'whitelist' => 0 ) );
		$wpdb->insert( $table, array( 'directive' => 'script-src', 'tagname' => 'v-capt', 'script' => 'y()', 'sha256' => 'c', 'nilsimsa' => str_repeat( '2', 64 ), 'clustername' => 'Cl_2', 'whitelist' => 1 ) );
		update_option( 'no-unsafe-inline_version', '1.3.1' );

		$this->upgrade( '1.4.0-dev', '1.3.1' );
		$options = (array) get_option( 'no-unsafe-inline' );
		$this->assertSame( 1, $options['normalize_tokens'] );
		$this->assertSame( 1, $options['emulate_strict-dynamic'] );
		$this->assertSame( 'Unclustered', $wpdb->get_var( "SELECT clustername FROM $table WHERE sha256 = 'b'" ) );

		// The user changes some of the new options in 1.4.0-dev.
		$options['normalize_tokens']             = 0;
		$options['admin_nonces']                 = 0;
		$options['violation_reports_per_minute'] = 50;
		$options['emulate_strict-dynamic']       = 0;
		update_option( 'no-unsafe-inline', $options );
		delete_option( \NUNIL\admin\No_Unsafe_Inline_Admin::DYNAMIC_SCRIPTS_NOTICE_OPTION );

		$before = self::snapshot();
		$this->upgrade( '1.4.0', '1.4.0-dev' );
		$after = self::snapshot();

		$this->assertSame( $before, $after );
		$this->assertSame( '1.4.0', get_option( 'no-unsafe-inline_version' ) );
	}
}
