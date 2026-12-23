<?php declare(strict_types=1);
/**
 * Data removed by uninstall.php and by the deactivation with remove_tables / remove_options.
 */
use NUNIL\includes\No_Unsafe_Inline_Deactivator as Deactivator;

final class Nunil_UninstallTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		require_once dirname( __DIR__ ) . '/includes/class-no-unsafe-inline-deactivator.php';
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The folder of the models.
	 *
	 * @return string
	 */
	private static function models_dir(): string {
		return trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'no-unsafe-inline';
	}

	/**
	 * The files of the models of this site.
	 *
	 * @return array<string>
	 */
	private static function models(): array {
		return (array) glob( self::models_dir() . '/nunil_*' );
	}

	/**
	 * Data of the plugin, as on a site that used it.
	 *
	 * @return int A user ID.
	 */
	private static function data(): int {
		\NUNIL\Nunil_Lib_Utils::set_last_modified( 'inline_scripts' );
		update_option( 'no-unsafe-inline_version', '1.4.0' );
		update_option( 'no-unsafe-inline-global-settings', array( 'expire_secs' => array() ) );
		add_option( 'no-unsafe-inline_page_cache_check', array( 'status' => 'ok' ), '', false );
		add_option( 'no-unsafe-inline_db_upgrading', time(), '', false );
		add_option( 'no-unsafe-inline-other', 1 );
		add_option( 'no-unsafe-inlinex', 1 );
		set_transient( 'nunil_upgrading_assets', array( 1 ), 0 );
		set_transient( 'nunil_violation_reports_abc', array( 1 ), MINUTE_IN_SECONDS );
		set_transient( 'no_unsafe_inline_admin_notice', 'x' );
		set_transient( 'no_unsafe_inline_admin_notice_1', 'x' );
		$user = self::factory()->user->create();
		update_user_option( $user, 'nunil_dismissed_notices', array( 'x' => 'y' ) );
		wp_mkdir_p( self::models_dir() );
		file_put_contents( self::models_dir() . '/nunil_inline_scripts.rbx', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( self::models_dir() . '/nunil_inline_scripts.rbx.1.tmp', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		\NUNIL\Nunil_Lib_Log::error( 'a line of the log' );
		return $user;
	}

	/**
	 * The options of the plugin left.
	 *
	 * @return array<string>
	 */
	private static function options_left(): array {
		global $wpdb;
		wp_cache_flush();
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%unsafe%inline%' OR option_name LIKE '%nunil%' ORDER BY option_name" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * True if a table exists (also a temporary one of the tests).
	 *
	 * @param string $table The table, without prefix.
	 * @return bool
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$columns  = $wpdb->get_results( 'SHOW COLUMNS FROM ' . $wpdb->prefix . 'nunil_' . $table ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $suppress );
		return ! empty( $columns );
	}

	public function test_uninstall_removes_everything(): void {
		$user = self::data();
		$this->assertTrue( self::table_exists( 'logs' ) );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'no-unsafe-inline/no-unsafe-inline.php' );
		}
		require dirname( __DIR__ ) . '/uninstall.php';

		$this->assertSame( array( 'no-unsafe-inlinex' ), self::options_left(), 'Until 1.3.x: no-unsafe-inline, -tools, -base-rule, -global-settings, -dbtables-mtime and the transients were left' );
		foreach ( array( 'inline_scripts', 'external_scripts', 'event_handlers', 'occurences', 'logs' ) as $table ) {
			$this->assertFalse( self::table_exists( $table ), $table . ' (until 1.3.x the logs table was left)' );
		}
		$this->assertFalse( get_user_option( 'nunil_dismissed_notices', $user ) );
		$this->assertSame( array(), self::models(), 'Until 1.3.x the models were left' );
	}

	public function test_deactivation_removes_the_data_if_set(): void {
		$user                      = self::data();
		$options                   = (array) get_option( 'no-unsafe-inline' );
		$options['remove_tables']  = 1;
		$options['remove_options'] = 1;
		update_option( 'no-unsafe-inline', $options );

		Deactivator::remove_site_data_if_set();

		$this->assertSame( array( 'no-unsafe-inlinex' ), self::options_left() );
		$this->assertFalse( self::table_exists( 'inline_scripts' ) );
		$this->assertFalse( self::table_exists( 'logs' ) );
		$this->assertFalse( get_user_option( 'nunil_dismissed_notices', $user ) );
		$this->assertSame( array(), self::models(), 'Models trained on the tables removed' );
	}

	public function test_deactivation_keeps_the_data_by_default(): void {
		self::data();
		Deactivator::remove_site_data_if_set();

		$this->assertContains( 'no-unsafe-inline', self::options_left() );
		$this->assertTrue( self::table_exists( 'inline_scripts' ) );
		$this->assertFileExists( self::models_dir() . '/nunil_inline_scripts.rbx' );

		$options                  = (array) get_option( 'no-unsafe-inline' );
		$options['remove_tables'] = 1;
		update_option( 'no-unsafe-inline', $options );
		Deactivator::remove_site_data_if_set();
		$this->assertContains( 'no-unsafe-inline', self::options_left(), 'Only the tables' );
		$this->assertFalse( self::table_exists( 'inline_scripts' ) );
	}

	public function test_the_folder_of_the_models_is_kept_with_other_files(): void {
		wp_mkdir_p( self::models_dir() );
		file_put_contents( self::models_dir() . '/nunil_event_handlers.rbx', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( self::models_dir() . '/other.txt', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		Deactivator::remove_models();
		$this->assertFileDoesNotExist( self::models_dir() . '/nunil_event_handlers.rbx' );
		$this->assertFileExists( self::models_dir() . '/other.txt' );
		wp_delete_file( self::models_dir() . '/other.txt' );
		Deactivator::remove_models();
		// Removed if empty (it may hold the folders of the sites of a network used by other tests).
		$this->assertSame( 2 < count( (array) @scandir( self::models_dir() ) ), is_dir( self::models_dir() ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
