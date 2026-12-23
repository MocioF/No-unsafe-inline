<?php declare(strict_types=1);
/**
 * Maintenance of the database: Nunil_Prune_Db and the deletions of Nunil_Lib_Db.
 */
use NUNIL\Nunil_Lib_Db as DB;

final class Nunil_Prune_DbTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Adds an external row.
	 *
	 * @param string $directive The directive.
	 * @param string $tagname   The tag name.
	 * @param string $path      The path and query, from the site URL.
	 * @param int    $whitelist 1 if whitelisted.
	 * @return int
	 */
	private static function external( string $directive, string $tagname, string $path, int $whitelist = 0 ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'nunil_external_scripts',
			array(
				'directive'  => $directive,
				'tagname'    => $tagname,
				'src_attrib' => site_url( $path ),
				'whitelist'  => $whitelist,
			)
		);
		return intval( $wpdb->insert_id );
	}

	/**
	 * The external rows.
	 *
	 * @return array<string> directive|tagname|path|whitelist, sorted.
	 */
	private static function externals(): array {
		global $wpdb;
		$rows = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'nunil_external_scripts', ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB
			$rows[] = $row['directive'] . '|' . $row['tagname'] . '|' . substr( $row['src_attrib'], strlen( site_url() ) ) . '|' . $row['whitelist'];
		}
		sort( $rows );
		return $rows;
	}

	public function test_the_same_url_in_two_directives_is_not_a_duplicate(): void {
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.2' );
		self::external( 'connect-src', 'link', '/wp-content/plugins/foo/a.js?ver=1.2', 1 );

		( new \NUNIL\Nunil_Prune_Db() )->prune_external_assets();

		$this->assertSame(
			array(
				'connect-src|link|/wp-content/plugins/foo/a.js?ver=1.2|1',
				'script-src|script|/wp-content/plugins/foo/a.js?ver=1.2|0',
			),
			self::externals(),
			'Until 1.3.x the whitelisted row of connect-src was deleted'
		);
	}

	public function test_old_versions_are_deleted_in_each_directive(): void {
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.1', 1 );
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.2' );
		self::external( 'connect-src', 'link', '/wp-content/plugins/foo/a.js?ver=1.1', 1 );
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/b.js?ver=1.0', 1 );
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/c.js?ver=1.0&lang=it', 1 );
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/c.js?ver=1.0&lang=en', 1 );

		( new \NUNIL\Nunil_Prune_Db() )->prune_external_assets();

		$this->assertSame(
			array(
				'connect-src|link|/wp-content/plugins/foo/a.js?ver=1.1|1',
				'script-src|script|/wp-content/plugins/foo/a.js?ver=1.2|0',
				'script-src|script|/wp-content/plugins/foo/b.js?ver=1.0|1',
				'script-src|script|/wp-content/plugins/foo/c.js?ver=1.0&lang=en|1',
				'script-src|script|/wp-content/plugins/foo/c.js?ver=1.0&lang=it|1',
			),
			self::externals()
		);
	}

	public function test_a_duplicate_keeps_the_whitelisted_row_and_its_occurrences(): void {
		global $wpdb;
		$not_wl = self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.2' );
		$wl     = self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.2', 1 );
		DB::insert_occ_in_db( $not_wl, 'external_scripts', 'https://example.org/page/' );
		DB::insert_occ_in_db( $wl, 'external_scripts', 'https://example.org/other/' );

		( new \NUNIL\Nunil_Prune_Db() )->prune_external_assets();

		$this->assertSame( array( 'script-src|script|/wp-content/plugins/foo/a.js?ver=1.2|1' ), self::externals() );
		$this->assertSame(
			array( strval( $wl ), strval( $wl ) ),
			$wpdb->get_col( 'SELECT itemid FROM ' . $wpdb->prefix . "nunil_occurences WHERE dbtable = 'external_scripts'" ), // phpcs:ignore WordPress.DB
			'The occurrences of both rows on the row kept (until 1.3.x on the deleted ID)'
		);
	}

	/**
	 * Two inline scripts in the same cluster.
	 *
	 * @return array<int>
	 */
	private static function cluster(): array {
		global $wpdb;
		$a = DB::insert_inl_in_db( 'script-src', 'script', 'var nunil_a = 1;', false, true );
		$b = DB::insert_inl_in_db( 'script-src', 'script', 'var nunil_a = 2;', false, true );
		$c = DB::insert_inl_in_db( 'script-src', 'script', 'var nunil_other = 3;', false, true );
		$wpdb->query( 'UPDATE ' . $wpdb->prefix . "nunil_inline_scripts SET clustername = 'Cl_test' WHERE ID IN (" . $a . ', ' . $b . ')' ); // phpcs:ignore WordPress.DB
		DB::insert_occ_in_db( $a, 'inline_scripts', 'https://example.org/' );
		DB::insert_occ_in_db( $c, 'inline_scripts', 'https://example.org/' );
		return array( $a, $b, $c );
	}

	public function test_deleting_two_rows_of_the_same_cluster(): void {
		global $wpdb;
		list( $a, $b, $c ) = self::cluster();
		$wpdb->last_error  = '';

		$this->assertSame( 2, DB::inl_delete( array( strval( $a ), strval( $b ) ) ), 'Until 1.3.x: Attempt to read property on null' );
		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'nunil_inline_scripts' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( strval( $c ) ), $wpdb->get_col( 'SELECT itemid FROM ' . $wpdb->prefix . 'nunil_occurences' ) ); // phpcs:ignore WordPress.DB
	}

	public function test_unclustering_and_whitelisting_two_rows_of_the_same_cluster(): void {
		global $wpdb;
		list( $a, $b ) = self::cluster();

		DB::inl_whitelist( array( strval( $a ), strval( $b ) ) );
		$this->assertSame( array( '1', '1' ), $wpdb->get_col( 'SELECT whitelist FROM ' . $wpdb->prefix . "nunil_inline_scripts WHERE clustername = 'Cl_test'" ) ); // phpcs:ignore WordPress.DB

		$this->assertSame( 2, DB::inl_uncluster( array( strval( $a ), strval( $b ) ) ) );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "nunil_inline_scripts WHERE clustername = 'Cl_test'" ) ); // phpcs:ignore WordPress.DB

		$this->assertSame( 0, DB::inl_uncluster( '999999' ), 'A row that does not exist' );
		$this->assertSame( 0, DB::inl_delete( '999999' ) );
	}

	public function test_orphan_occurrences_of_every_table_mark_the_occurrences_as_modified(): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'nunil_occurences', array( 'dbtable' => 'inline_scripts', 'itemid' => 999999, 'pageurl' => 'https://example.org/', 'pageurl_hash' => hash( 'sha256', 'https://example.org/' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'no-unsafe-inline-dbtables-mtime', array( 'occurences' => 1 ) );

		$report = ( new \NUNIL\Nunil_Prune_Db() )->delete_orphan_occurences();

		$this->assertStringContainsString( 'Deleted 1 orphaned lines from occurences table linked to deleted entries in inline_scripts', $report );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'nunil_occurences' ) ); // phpcs:ignore WordPress.DB
		$this->assertGreaterThan( 1, ( (array) get_option( 'no-unsafe-inline-dbtables-mtime' ) )['occurences'], 'Until 1.3.x only the orphans of the last table (event_handlers) counted' );
	}

	public function test_pruning_without_deletions_does_not_mark_the_external_scripts(): void {
		self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.2' );
		update_option( 'no-unsafe-inline-dbtables-mtime', array( 'external_scripts' => 1 ) );
		( new \NUNIL\Nunil_Prune_Db() )->prune_external_assets();
		$this->assertSame( 1, ( (array) get_option( 'no-unsafe-inline-dbtables-mtime' ) )['external_scripts'] );

		self::external( 'script-src', 'script', '/wp-content/plugins/foo/a.js?ver=1.1' );
		( new \NUNIL\Nunil_Prune_Db() )->prune_external_assets();
		$this->assertGreaterThan( 1, ( (array) get_option( 'no-unsafe-inline-dbtables-mtime' ) )['external_scripts'] );
	}

	public function test_big_clusters_keep_the_newest_rows(): void {
		global $wpdb;
		$limit = new ReflectionProperty( \NUNIL\Nunil_Prune_Db::class, 'cluster_limit' );
		nunil_test_accessible( $limit );
		$previous = $limit->getValue();
		$limit->setValue( null, 2 );
		try {
			$ids = array();
			for ( $i = 0; $i < 4; $i++ ) {
				$ids[] = DB::insert_inl_in_db( 'script-src', 'script', 'var nunil_big = ' . $i . ';', false, true );
				$wpdb->insert( $wpdb->prefix . 'nunil_occurences', array( 'dbtable' => 'inline_scripts', 'itemid' => end( $ids ), 'pageurl' => 'https://example.org/', 'pageurl_hash' => hash( 'sha256', 'https://example.org/' ), 'lastseen' => gmdate( 'Y-m-d H:i:s', 1700000000 + $i * 86400 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			$wpdb->query( 'UPDATE ' . $wpdb->prefix . "nunil_inline_scripts SET clustername = 'Cl_big'" ); // phpcs:ignore WordPress.DB

			( new \NUNIL\Nunil_Prune_Db() )->prune_big_clusters();
		} finally {
			$limit->setValue( null, $previous );
		}
		$this->assertSame( array( strval( $ids[2] ), strval( $ids[3] ) ), $wpdb->get_col( 'SELECT ID FROM ' . $wpdb->prefix . 'nunil_inline_scripts ORDER BY ID' ) ); // phpcs:ignore WordPress.DB
	}
}
