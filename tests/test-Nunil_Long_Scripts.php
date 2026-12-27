<?php declare(strict_types=1);
/**
 * Inline scripts and event handlers longer than 65535 bytes (DB version 1.1, plugin 1.4.0).
 *
 * As a TEXT the script column could not hold them: wpdb refused the row without an error and
 * the script could never be whitelisted (for example some inline scripts of the block editor,
 * with preloaded data or translations).
 *
 * Some tests change the script columns back to TEXT (ALTER TABLE): the statements commit the
 * transaction of the test, so tear_down() restores the current schema, empties the tables
 * and commits.
 */

use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_Long_ScriptsTest extends \WP_UnitTestCase {

	/**
	 * Whether the test changed the schema.
	 *
	 * @var bool
	 */
	private $schema_changed = false;

	/**
	 * Values of $_SERVER changed by the tests.
	 *
	 * @var array<string, mixed>
	 */
	private $server = array();

	/**
	 * The policy sent by the plugin.
	 *
	 * @var string
	 */
	private $csp = '';

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'HTTP_HOST', 'REQUEST_URI' ) as $key ) {
			$this->server[ $key ] = $_SERVER[ $key ] ?? null;
		}
		\NUNIL\no_unsafe_inline_activate( false );
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = '/long-scripts/';
		$options                       = (array) get_option( 'no-unsafe-inline' );
		$options['script-src_enabled'] = 1;
		$options['log_level']          = 'error';
		$options['log_driver']         = 'db';
		update_option( 'no-unsafe-inline', $options );
		( new \NUNIL\includes\No_Unsafe_Inline() )->load_logger();
	}

	public function tear_down(): void {
		global $wpdb;
		remove_all_filters( 'nunil_output_csp_headers_header_csp' );
		if ( $this->schema_changed ) {
			update_option( 'no-unsafe-inline_db_version', '1.0' );
			delete_option( 'no-unsafe-inline_db_upgrading' );
			DB::maybe_upgrade_db();
			foreach ( array( 'inline_scripts', 'event_handlers', 'occurences', 'logs' ) as $table ) {
				$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'nunil_' . $table );
			}
			$wpdb->query( 'COMMIT' );
			$this->schema_changed = false;
		}
		\NUNIL\no_unsafe_inline_deactivate( false );
		foreach ( $this->server as $key => $value ) {
			if ( null === $value ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}
		parent::tear_down();
	}

	/**
	 * A script of about this many bytes, like the inline scripts of the block editor.
	 *
	 * @param int $bytes The length.
	 * @return string
	 */
	private static function long_script( int $bytes ): string {
		$data = array();
		for ( $i = 0; strlen( (string) wp_json_encode( $data ) ) < $bytes; $i++ ) {
			$data[ '/wp/v2/item/' . $i ] = array(
				'body'    => array(
					'title' => 'Elemento è ' . $i,
					'slug'  => 'elemento-' . $i,
				),
				'headers' => array( 'Allow' => 'GET' ),
			);
		}
		return "\nwp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( " . wp_json_encode( $data ) . " ) );\n";
	}

	/**
	 * Type of the script column of a table of the plugin.
	 *
	 * @param string $table The table without prefix.
	 * @return string
	 */
	private static function script_type( string $table ): string {
		global $wpdb;
		$row = $wpdb->get_row( 'SHOW COLUMNS FROM ' . $wpdb->prefix . 'nunil_' . $table . " LIKE 'script'", ARRAY_A );
		return strtolower( strval( $row['Type'] ) );
	}

	/**
	 * Changes the script columns back to TEXT, as in DB version 1.0 (plugin 1.3.x).
	 *
	 * @return void
	 */
	private function downgrade_schema(): void {
		global $wpdb;
		$this->schema_changed = true;
		$wpdb->query( 'ALTER TABLE ' . $wpdb->prefix . 'nunil_inline_scripts MODIFY script TEXT NOT NULL' );
		$wpdb->query( 'ALTER TABLE ' . $wpdb->prefix . 'nunil_event_handlers MODIFY script TEXT NOT NULL' );
		update_option( 'no-unsafe-inline_db_version', '1.0' );
		self::forget_wpdb_metadata();
	}

	/**
	 * Forgets the column metadata cached by wpdb, which describe the schema before the change.
	 *
	 * @return void
	 */
	private static function forget_wpdb_metadata(): void {
		global $wpdb;
		foreach ( array( 'col_meta', 'table_charset' ) as $name ) {
			$property = new ReflectionProperty( $wpdb, $name );
			nunil_test_accessible( $property );
			$property->setValue( $wpdb, array() );
		}
	}

	private function count_rows( string $table, string $where = '1=1' ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return intval( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'nunil_' . $table . ' WHERE ' . $where ) );
	}

	private static function page( string $body ): string {
		return '<!DOCTYPE html><html><head><title>T</title></head><body>' . $body . '</body></html>';
	}

	private function capture( string $body ): void {
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( self::page( $body ) );
		$capture->capture_tags( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );
		$capture->capture_handlers();
	}

	/**
	 * The script-src directive of the policy sent for a page, with the inline scripts by hash.
	 *
	 * @param string $body The body of the page.
	 * @return string
	 */
	private function script_src( string $body ): string {
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'inline_scripts_mode' => 'sha256' ) ) );
		wp_cache_flush();
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$output = $public->filter_final_output( self::page( $body ) );
		$public->output_csp_headers( $output );
		preg_match( '/script-src [^;]*/', $this->csp, $m );
		return $m[0] ?? '';
	}

	public function test_script_columns_are_longtext(): void {
		$this->assertSame( 'longtext', self::script_type( 'inline_scripts' ) );
		$this->assertSame( 'longtext', self::script_type( 'event_handlers' ) );
		$this->assertSame( array(), DB::check_schema() );
	}

	public function test_long_inline_script_is_captured_and_allowed_once_whitelisted(): void {
		global $wpdb;
		$script = self::long_script( 200000 );
		$this->assertGreaterThan( 65535, strlen( $script ) );

		$this->capture( '<script>' . $script . '</script>' );

		$row = $wpdb->get_row( 'SELECT ID, script, sha256 FROM ' . $wpdb->prefix . "nunil_inline_scripts WHERE tagname = 'script'", ARRAY_A );
		$this->assertIsArray( $row, 'The script is in the table' );
		$this->assertSame( $script, $row['script'] );
		$this->assertSame( 1, $this->count_rows( 'occurences', "dbtable = 'inline_scripts' AND itemid = " . intval( $row['ID'] ) ) );

		$hash = "'sha256-" . $row['sha256'] . "'";
		$this->assertStringNotContainsString( $hash, $this->script_src( '<script>' . $script . '</script>' ), 'Not whitelisted yet' );

		$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'nunil_inline_scripts SET whitelist = 1 WHERE ID = ' . intval( $row['ID'] ) );
		$this->assertStringContainsString( $hash, $this->script_src( '<script>' . $script . '</script>' ) );
	}

	public function test_long_event_handler_is_captured(): void {
		global $wpdb;
		$handler = 'go(' . wp_json_encode( str_repeat( 'abcdefgh', 10000 ) ) . ')';

		$this->capture( '<button id="b" onclick="' . esc_attr( $handler ) . '">x</button>' );

		$this->assertSame( $handler, $wpdb->get_var( 'SELECT script FROM ' . $wpdb->prefix . 'nunil_event_handlers' ) );
		$this->assertSame( 1, $this->count_rows( 'occurences', "dbtable = 'event_handlers'" ) );
	}

	public function test_upgrade_of_the_script_columns(): void {
		global $wpdb;
		$this->downgrade_schema();
		$problems = DB::check_schema();
		$this->assertContains( 'column script in ' . $wpdb->prefix . 'nunil_inline_scripts is not LONGTEXT', $problems );
		$this->assertContains( 'column script in ' . $wpdb->prefix . 'nunil_event_handlers is not LONGTEXT', $problems );

		DB::maybe_upgrade_db();
		self::forget_wpdb_metadata();

		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertSame( 'longtext', self::script_type( 'inline_scripts' ) );
		$this->assertSame( 'longtext', self::script_type( 'event_handlers' ) );
		$this->assertSame( array(), DB::check_schema() );
		$this->assertGreaterThan( 0, DB::insert_inl_in_db( 'script-src', 'script', self::long_script( 100000 ), false, true ) );
	}

	public function test_failed_insert_is_logged_without_occurrence(): void {
		global $wpdb;
		$this->downgrade_schema();
		$script  = self::long_script( 100000 );
		$handler = 'go(' . wp_json_encode( str_repeat( 'abcdefgh', 10000 ) ) . ')';

		$this->capture( '<script>' . $script . '</script><button id="b" onclick="' . esc_attr( $handler ) . '">x</button><script>var short = 1;</script>' );

		$this->assertSame( 1, $this->count_rows( 'inline_scripts', "tagname = 'script'" ), 'Only the short script' );
		$this->assertSame( 0, $this->count_rows( 'event_handlers' ) );
		$this->assertSame( 1, $this->count_rows( 'occurences' ), 'No occurrence of the missing rows' );
		$this->assertSame( 0, $this->count_rows( 'occurences', 'itemid = 0' ) );

		$messages = $wpdb->get_col( 'SELECT message FROM ' . $wpdb->prefix . "nunil_logs WHERE level = 'error'" );
		$this->assertCount( 2, $messages );
		$sha256 = \NUNIL\Nunil_Capture::calculate_hash( 'sha256', $script, true );
		$this->assertStringContainsString( 'The inline script sha256-' . $sha256 . ' (' . number_format_i18n( strlen( $script ) ) . ' bytes) could not be inserted in the database: WordPress database error: Processing the value for the following field failed: script.', $messages[0] );
		$this->assertMatchesRegularExpression( '/^The event handler onclick of button sha256-\S+ \(80,\d{3} bytes\) could not be inserted in the database: WordPress database error: Processing the value for the following field failed: script\./', $messages[1] );
		$this->assertStringNotContainsString( 'createPreloadingMiddleware', implode( '', $messages ), 'The script is not logged' );
	}

	public function test_code_preview(): void {
		$short = \NUNIL\Nunil_Lib_Utils::code_preview( 'var a = 1;' );
		$this->assertSame(
			array(
				'code' => 'var a = 1;',
				'note' => '',
			),
			$short
		);

		$code    = str_repeat( 'è', 25000 );
		$preview = \NUNIL\Nunil_Lib_Utils::code_preview( $code );
		$this->assertSame( str_repeat( 'è', \NUNIL\Nunil_Lib_Utils::CODE_PREVIEW_LENGTH ), $preview['code'], 'Cut by characters, not bytes' );
		$this->assertSame( '<p class="nunil-code-truncated">Showing the first 20,000 of 25,000 characters.</p>', $preview['note'] );
	}
}
