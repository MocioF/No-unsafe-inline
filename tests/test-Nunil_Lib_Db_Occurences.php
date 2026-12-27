<?php declare(strict_types=1);
/**
 * Occurrences table: pageurl_hash, indexes and update from DB version 1.0 (plugin 1.4.0).
 *
 * Some tests change the schema back to DB version 1.0 (ALTER TABLE): the statements commit
 * the transaction of the test, so tear_down() restores the current schema, empties the
 * occurrences table and commits.
 */

use NUNIL\Nunil_Lib_Db as DB;

final class Nunil_Lib_Db_OccurencesTest extends \WP_UnitTestCase {

	/**
	 * Whether the test changed the schema.
	 *
	 * @var bool
	 */
	private $schema_changed = false;

	/**
	 * Filter on the queries that makes ALTER TABLE fail.
	 *
	 * @var callable|null
	 */
	private $block_alter = null;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		self::reset_cache();
	}

	public function tear_down(): void {
		global $wpdb;
		$this->allow_alter();
		if ( $this->schema_changed ) {
			update_option( 'no-unsafe-inline_db_version', '1.0' );
			delete_option( 'no-unsafe-inline_db_upgrading' );
			DB::maybe_upgrade_db();
			$wpdb->query( 'DELETE FROM ' . self::table() );
			$wpdb->query( 'COMMIT' );
			$this->schema_changed = false;
		}
		self::reset_cache();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The occurrences table.
	 *
	 * @return string
	 */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nunil_occurences';
	}

	/**
	 * Forgets whether pageurl_hash is available (cached for the request).
	 *
	 * @return void
	 */
	private static function reset_cache(): void {
		$property = new ReflectionProperty( DB::class, 'occ_hash_ready' );
		nunil_test_accessible( $property );
		$property->setValue( null, null );
	}

	/**
	 * Columns of the occurrences table.
	 *
	 * @return array<string, string> Name => type.
	 */
	private static function columns(): array {
		global $wpdb;
		$columns = array();
		foreach ( (array) $wpdb->get_results( 'SHOW COLUMNS FROM ' . self::table(), ARRAY_A ) as $row ) {
			$columns[ strval( $row['Field'] ) ] = strtolower( strval( $row['Type'] ) );
		}
		return $columns;
	}

	/**
	 * Indexes of the occurrences table.
	 *
	 * @return array<string, array<string>> Name => columns.
	 */
	private static function indexes(): array {
		global $wpdb;
		$indexes = array();
		foreach ( (array) $wpdb->get_results( 'SHOW INDEX FROM ' . self::table(), ARRAY_A ) as $row ) {
			$indexes[ strval( $row['Key_name'] ) ][ intval( $row['Seq_in_index'] ) - 1 ] = strval( $row['Column_name'] );
		}
		return $indexes;
	}

	/**
	 * Changes the occurrences table back to DB version 1.0.
	 *
	 * @return void
	 */
	private function downgrade_schema(): void {
		global $wpdb;
		$this->schema_changed = true;
		$wpdb->query( 'ALTER TABLE ' . self::table() . ' DROP INDEX page_item_ind, DROP INDEX item_ind, DROP COLUMN pageurl_hash, MODIFY pageurl VARCHAR(255)' );
		$wpdb->query( 'DELETE FROM ' . self::table() );
		update_option( 'no-unsafe-inline_db_version', '1.0' );
		self::reset_cache();
		self::forget_wpdb_metadata();
	}

	/**
	 * Forgets the column metadata cached by wpdb, which describe the schema before the change.
	 *
	 * wpdb checks the queries with non-ASCII characters against the charset of the columns:
	 * with stale metadata a lookup by a URL with accented letters can fail.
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

	public function test_schema_after_activation(): void {
		$columns = self::columns();
		$this->assertSame( 'text', $columns['pageurl'] );
		$this->assertSame( 'char(64)', $columns['pageurl_hash'] );
		$indexes = self::indexes();
		$this->assertSame( array( 'pageurl_hash', 'dbtable', 'itemid' ), $indexes['page_item_ind'] );
		$this->assertSame( array( 'dbtable', 'itemid' ), $indexes['item_ind'] );
		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
	}

	public function test_insert_and_lookup_by_hash(): void {
		global $wpdb;
		$url = 'https://example.org/pagina/?a=1';
		$id  = DB::insert_occ_in_db( 7, 'inline_scripts', $url );
		$this->assertGreaterThan( 0, $id, $wpdb->last_error );
		$this->assertSame( hash( 'sha256', $url ), $wpdb->get_var( $wpdb->prepare( 'SELECT pageurl_hash FROM ' . self::table() . ' WHERE ID = %d', $id ) ) );
		$this->assertSame( $id, DB::get_occ_id( 7, 'inline_scripts', $url ) );
		$this->assertNull( DB::get_occ_id( 7, 'event_handlers', $url ) );
		$this->assertNull( DB::get_occ_id( 8, 'inline_scripts', $url ) );
		$this->assertSame( array( "inline_scripts\0" . '7' => $id ), DB::get_occ_ids_for_page( $url ) );
	}

	public function test_long_url_is_recorded(): void {
		global $wpdb;
		$url = 'https://example.org/?q=' . str_repeat( 'a', 300 );
		$id  = DB::insert_occ_in_db( 3, 'inline_scripts', $url );
		$this->assertGreaterThan( 0, $id, $wpdb->last_error );
		$this->assertSame( $url, $wpdb->get_var( $wpdb->prepare( 'SELECT pageurl FROM ' . self::table() . ' WHERE ID = %d', $id ) ) );
		$this->assertSame( $id, DB::get_occ_id( 3, 'inline_scripts', $url ) );
	}

	public function test_url_comparison_is_exact(): void {
		$id = DB::insert_occ_in_db( 5, 'inline_scripts', 'https://example.org/Pagina' );
		$this->assertSame( $id, DB::get_occ_id( 5, 'inline_scripts', 'https://example.org/Pagina' ) );
		$this->assertNull( DB::get_occ_id( 5, 'inline_scripts', 'https://example.org/pagina' ) );
		$this->assertNull( DB::get_occ_id( 5, 'inline_scripts', 'https://example.org/Pàgina' ) );
	}

	public function test_upgrade_from_db_version_1_0(): void {
		global $wpdb;
		$this->downgrade_schema();
		$this->assertArrayNotHasKey( 'pageurl_hash', self::columns() );

		// Before the update the old schema keeps working.
		$urls = array( 'https://example.org/', 'https://example.org/àèì/?q=1', 'https://example.org/b' );
		$ids  = array();
		foreach ( $urls as $i => $url ) {
			$ids[ $i ] = DB::insert_occ_in_db( 10 + $i, 'inline_scripts', $url );
			$this->assertGreaterThan( 0, $ids[ $i ], $wpdb->last_error );
			$this->assertSame( $ids[ $i ], DB::get_occ_id( 10 + $i, 'inline_scripts', $url ) );
		}

		DB::maybe_upgrade_db();
		self::forget_wpdb_metadata();

		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertSame( 'text', self::columns()['pageurl'] );
		$this->assertArrayHasKey( 'page_item_ind', self::indexes() );
		$this->assertArrayHasKey( 'item_ind', self::indexes() );
		foreach ( $urls as $i => $url ) {
			$this->assertSame( hash( 'sha256', $url ), $wpdb->get_var( $wpdb->prepare( 'SELECT pageurl_hash FROM ' . self::table() . ' WHERE ID = %d', $ids[ $i ] ) ), $url );
			$this->assertSame( $ids[ $i ], DB::get_occ_id( 10 + $i, 'inline_scripts', $url ) );
		}
		$this->assertFalse( get_option( 'no-unsafe-inline_db_upgrading' ) );

		// A second run changes nothing.
		update_option( 'no-unsafe-inline_db_version', '1.0' );
		DB::maybe_upgrade_db();
		$this->assertSame( 3, intval( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ) ) );
		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
	}

	public function test_upgrade_waits_for_a_running_one(): void {
		$this->downgrade_schema();
		update_option( 'no-unsafe-inline_db_upgrading', time(), false );

		DB::maybe_upgrade_db();

		$this->assertSame( '1.0', get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertArrayNotHasKey( 'pageurl_hash', self::columns() );

		// A lock older than 10 minutes is ignored.
		update_option( 'no-unsafe-inline_db_upgrading', time() - 601, false );
		DB::maybe_upgrade_db();
		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertArrayHasKey( 'pageurl_hash', self::columns() );
	}

	/**
	 * Makes every ALTER TABLE fail, as for a database user without the ALTER privilege.
	 *
	 * @return void
	 */
	private function block_alter(): void {
		$this->block_alter = static function ( $query ) {
			return 0 === stripos( ltrim( $query ), 'ALTER TABLE' ) ? '' : $query;
		};
		add_filter( 'query', $this->block_alter );
	}

	/**
	 * Removes the filter added by block_alter().
	 *
	 * @return void
	 */
	private function allow_alter(): void {
		if ( null !== $this->block_alter ) {
			remove_filter( 'query', $this->block_alter );
			$this->block_alter = null;
		}
	}

	public function test_check_schema_after_activation(): void {
		$this->assertSame( array(), DB::check_schema() );
	}

	public function test_check_schema_finds_the_problems(): void {
		global $wpdb;
		$this->downgrade_schema();
		$problems = DB::check_schema();
		$table    = $wpdb->prefix . 'nunil_occurences';
		$this->assertContains( 'missing column pageurl_hash in ' . $table, $problems );
		$this->assertContains( 'column pageurl in ' . $table . ' is not TEXT', $problems );
		$this->assertContains( 'missing index page_item_ind in ' . $table, $problems );
		$this->assertContains( 'missing index item_ind in ' . $table, $problems );

		$wpdb->query( 'DROP TABLE ' . $wpdb->prefix . 'nunil_logs' );
		$this->assertContains( 'missing table ' . $wpdb->prefix . 'nunil_logs', DB::check_schema() );
	}

	public function test_check_schema_finds_rows_without_hash(): void {
		global $wpdb;
		DB::insert_occ_in_db( 1, 'inline_scripts', 'https://example.org/a' );
		DB::insert_occ_in_db( 2, 'inline_scripts', 'https://example.org/b' );
		$wpdb->query( 'UPDATE ' . self::table() . ' SET pageurl_hash = NULL' );

		$this->assertSame( array( '2 occurrences without the hash of the page URL' ), DB::check_schema() );
		$this->assertSame( array(), DB::check_schema( false ) );
	}

	public function test_failed_update_keeps_the_previous_version(): void {
		global $wpdb;
		// No query on the missing column: wpdb would print the database error.
		$this->expectOutputString( '' );
		$this->downgrade_schema();
		$this->block_alter();

		DB::maybe_upgrade_db();

		// The version is not registered and the occurrences keep working as in DB version 1.0.
		$this->assertSame( '1.0', get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertArrayNotHasKey( 'pageurl_hash', self::columns() );
		self::forget_wpdb_metadata();
		$id = DB::insert_occ_in_db( 9, 'inline_scripts', 'https://example.org/c' );
		$this->assertGreaterThan( 0, $id, $wpdb->last_error );
		$this->assertSame( $id, DB::get_occ_id( 9, 'inline_scripts', 'https://example.org/c' ) );

		// The lock stays: no new attempt before 10 minutes.
		$this->assertNotFalse( get_option( 'no-unsafe-inline_db_upgrading' ) );
		$this->allow_alter();
		DB::maybe_upgrade_db();
		$this->assertSame( '1.0', get_option( 'no-unsafe-inline_db_version' ) );

		// After 10 minutes the update is tried again.
		update_option( 'no-unsafe-inline_db_upgrading', time() - 601, false );
		DB::maybe_upgrade_db();
		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertFalse( get_option( 'no-unsafe-inline_db_upgrading' ) );
		$this->assertSame( array(), DB::check_schema() );
		self::forget_wpdb_metadata();
		$this->assertSame( $id, DB::get_occ_id( 9, 'inline_scripts', 'https://example.org/c' ) );
	}

	public function test_db_version_cell(): void {
		$cell = \NUNIL\Nunil_Admin_Support_Box::db_version_cell();
		$this->assertSame( '<td data-th="Version" class="nunil_req_ok">' . NO_UNSAFE_INLINE_DB_VERSION . '</td>', $cell );

		$this->downgrade_schema();
		$cell = \NUNIL\Nunil_Admin_Support_Box::db_version_cell();
		$this->assertStringContainsString( 'class="nunil_req_fail">1.0<br>expected version ' . NO_UNSAFE_INLINE_DB_VERSION . '<br>missing column pageurl_hash', $cell );

		delete_option( 'no-unsafe-inline_db_version' );
		$this->assertStringContainsString( '>not registered<br>expected version ' . NO_UNSAFE_INLINE_DB_VERSION, \NUNIL\Nunil_Admin_Support_Box::db_version_cell() );
	}
}
