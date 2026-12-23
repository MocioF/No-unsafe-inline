<?php declare(strict_types=1);
/**
 * Contents whitelisted by cluster added to the database with add_wl_by_cluster_to_db
 * (Nunil_Manipulate_DOM::insert_new_inline_in_db(), insert_new_event_in_db()).
 */
final class Nunil_Cluster_InsertsTest extends \WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
	}

	public function set_up(): void {
		global $nunil_fibers;
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		Nunil_Bench_Runner::delete_models();
		$nunil_fibers = array();
	}

	public function tear_down(): void {
		global $nunil_fibers;
		$nunil_fibers = array();
		remove_action( 'shutdown', array( \Rubix\ML\Classifiers\Nunil_Knn_Trainer::class, 'save_pending_models' ), PHP_INT_MAX );
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Manipulates a page and runs the deferred jobs, as the mu-plugin does at shutdown.
	 *
	 * @param string $body The content of the body.
	 * @return string
	 */
	private function manipulate_and_run_jobs( string $body ): string {
		global $nunil_fibers;
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body>' . $body . '</body></html>' );
		$html = (string) $dom->get_manipulated();
		if ( is_array( $nunil_fibers ) ) {
			foreach ( $nunil_fibers as $fiber ) {
				$fiber->start();
			}
		}
		$nunil_fibers = array();
		return $html;
	}

	/**
	 * Calls a private method of a new Nunil_Manipulate_DOM.
	 *
	 * @param string       $method The method.
	 * @param array<mixed> $args   The arguments.
	 * @return mixed
	 */
	private function call( string $method, array $args ) {
		$dom        = new \NUNIL\Nunil_Manipulate_DOM();
		$reflection = new ReflectionMethod( $dom, $method );
		nunil_test_accessible( $reflection );
		return $reflection->invokeArgs( $dom, $args );
	}

	/**
	 * The hashes array of decide().
	 *
	 * @param string $content The content.
	 * @param bool   $utf8    As in decide().
	 * @return array<string>
	 */
	private static function hashes( string $content, bool $utf8 ): array {
		return array(
			'sha256' => (string) \NUNIL\Nunil_Capture::calculate_hash( 'sha256', $content, $utf8 ),
			'sha384' => (string) \NUNIL\Nunil_Capture::calculate_hash( 'sha384', $content, $utf8 ),
			'sha512' => (string) \NUNIL\Nunil_Capture::calculate_hash( 'sha512', $content, $utf8 ),
			'in_use' => 'sha256',
		);
	}

	/**
	 * Rows of a table of the plugin.
	 *
	 * @param string $table The table, without prefix.
	 * @param string $where The condition.
	 * @return array<array<string, mixed>>
	 */
	private static function rows( string $table, string $where ): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'nunil_' . $table . ' WHERE ' . $where, ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Occurrences of a row.
	 *
	 * @param int    $id    The ID of the row.
	 * @param string $table The table of the row.
	 * @return int
	 */
	private static function occurrences( int $id, string $table ): int {
		return count( self::rows( 'occurences', 'itemid = ' . $id . " AND dbtable = '" . $table . "'" ) );
	}

	public function test_a_style_attribute_whitelisted_by_cluster_is_added_to_the_database(): void {
		$html = $this->manipulate_and_run_jobs( '<div style="display:none;">x</div>' );
		$this->assertStringContainsString( 'data-nunil-ils=', $html, 'Allowed by the cluster of the common styles' );

		$rows = self::rows( 'inline_scripts', "script = 'display:none;'" );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'style-src', $rows[0]['directive'] );
		$this->assertSame( 'div', $rows[0]['tagname'] );
		$this->assertSame( 'Cl_attr_common', $rows[0]['clustername'] );
		$this->assertSame( '1', strval( $rows[0]['whitelist'] ) );
		$this->assertSame( self::hashes( 'display:none;', false )['sha256'], $rows[0]['sha256'], 'Hash of a style attribute, not converted to UTF-8 as in the capture' );
		$this->assertSame( 1, self::occurrences( intval( $rows[0]['ID'] ), 'inline_scripts' ) );
	}

	public function test_a_style_attribute_is_not_added_without_the_option(): void {
		$options                            = (array) get_option( 'no-unsafe-inline' );
		$options['add_wl_by_cluster_to_db'] = 0;
		update_option( 'no-unsafe-inline', $options );

		$html = $this->manipulate_and_run_jobs( '<div style="display:none;">x</div>' );
		$this->assertStringContainsString( 'data-nunil-ils=', $html );
		$this->assertCount( 0, self::rows( 'inline_scripts', "script = 'display:none;'" ) );
	}

	public function test_an_inline_script_already_in_the_database_is_whitelisted_with_its_cluster(): void {
		$content = 'var nunil_cluster_insert = 1;';
		$id      = \NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', $content, false, true );

		$this->call( 'insert_new_inline_in_db', array( 'script', $content, self::hashes( $content, true ), 'abc', 'Cl_test' ) );
		$this->call( 'insert_new_inline_in_db', array( 'script', $content, self::hashes( $content, true ), 'abc', 'Cl_test' ) );

		$rows = self::rows( 'inline_scripts', 'ID = ' . $id );
		$this->assertSame( 'Cl_test', $rows[0]['clustername'] );
		$this->assertSame( '1', strval( $rows[0]['whitelist'] ) );
		$this->assertCount( 1, self::rows( 'inline_scripts', "script = '" . $content . "'" ), 'No new row' );
		$this->assertSame( 1, self::occurrences( $id, 'inline_scripts' ), 'One occurrence for the page, updated the second time' );
	}

	public function test_a_new_event_handler_is_added_whitelisted(): void {
		$row = array(
			'tagname'         => 'button',
			'tagid'           => 'b1',
			'event_attribute' => 'onclick',
			'script'          => 'nunilClusterInsert(this);',
		);
		$this->call( 'insert_new_event_in_db', array( $row, self::hashes( $row['script'], true ), 'abc', 'Cl_evh' ) );

		$rows = self::rows( 'event_handlers', "script = 'nunilClusterInsert(this);'" );
		$this->assertCount( 1, $rows );
		$this->assertSame( array( 'button', 'b1', 'onclick', 'Cl_evh', '1' ), array( $rows[0]['tagname'], $rows[0]['tagid'], $rows[0]['event_attribute'], $rows[0]['clustername'], strval( $rows[0]['whitelist'] ) ) );
		$this->assertSame( self::hashes( $row['script'], true )['sha256'], $rows[0]['sha256'] );
		$this->assertSame( 1, self::occurrences( intval( $rows[0]['ID'] ), 'event_handlers' ) );
	}

	public function test_an_event_handler_already_in_the_database_is_whitelisted_with_its_cluster(): void {
		$row = array(
			'tagname'         => 'button',
			'tagid'           => 'b1',
			'event_attribute' => 'onclick',
			'script'          => 'nunilClusterInsert(this);',
		);
		$id  = \NUNIL\Nunil_Lib_Db::insert_evh_in_db( $row );

		$this->call( 'insert_new_event_in_db', array( $row, self::hashes( $row['script'], true ), 'abc', 'Cl_evh' ) );
		$this->call( 'insert_new_event_in_db', array( $row, self::hashes( $row['script'], true ), 'abc', 'Cl_evh' ) );

		$rows = self::rows( 'event_handlers', 'ID = ' . $id );
		$this->assertSame( 'Cl_evh', $rows[0]['clustername'] );
		$this->assertSame( '1', strval( $rows[0]['whitelist'] ) );
		$this->assertCount( 1, self::rows( 'event_handlers', "script = 'nunilClusterInsert(this);'" ), 'No new row' );
		$this->assertSame( 1, self::occurrences( $id, 'event_handlers' ) );

		$other       = $row;
		$other['tagid'] = 'b2';
		$this->call( 'insert_new_event_in_db', array( $other, self::hashes( $row['script'], true ), 'abc', 'Cl_evh' ) );
		$this->assertCount( 2, self::rows( 'event_handlers', "script = 'nunilClusterInsert(this);'" ), 'Another element: another row' );
	}
}
