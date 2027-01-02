<?php declare(strict_types=1);
/**
 * Rows added by the CSP violation reports (tag "v-capt").
 *
 * The endpoint that receives the reports is public while capture is enabled: anyone can
 * send reports with inline samples, which are saved as not whitelisted rows with tag
 * v-capt. Until they are approved, these rows must not be used to train the classifiers,
 * must not be grouped in clusters and must not be approved together with other rows.
 */
final class Nunil_Report_RowsTest extends \WP_UnitTestCase {

	/**
	 * A short inline style with a variable color, as the ones of style attributes.
	 *
	 * @var string
	 */
	const SHORT_STYLE = 'display:none;margin:0;color:#%s';

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		Nunil_Bench_Runner::delete_models();
		add_filter( 'no_unsafe_inline_violation_reports_per_minute', '__return_zero' );
	}

	public function tear_down(): void {
		remove_filter( 'no_unsafe_inline_violation_reports_per_minute', '__return_zero' );
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Sends a report-uri report of a blocked inline style attribute to the endpoint.
	 *
	 * @param array<int, string> $samples The samples, one report each.
	 * @return void
	 */
	private function send_reports( array $samples ): void {
		$reports = array();
		foreach ( $samples as $sample ) {
			$reports[] = array(
				'type' => 'csp-violation',
				'body' => array(
					'documentURL'        => home_url( '/' ),
					'blockedURL'         => 'inline',
					'sourceFile'         => home_url( '/' ),
					'effectiveDirective' => 'style-src-attr',
					'sample'             => $sample,
				),
			);
		}
		$request = new \WP_REST_Request( 'POST', '/no-unsafe-inline/v1/capture-by-violation' );
		$request->set_header( 'Content-Type', 'application/reports+json' );
		$request->set_body( (string) wp_json_encode( $reports ) );
		( new \NUNIL\Nunil_Capture_CSP_Violations() )->capture_violations( $request );
	}

	/**
	 * Short styles, all within the DBSCAN radius of each other.
	 *
	 * @param int $count How many.
	 * @param int $seed  The seed of the colors.
	 * @return array<int, string>
	 */
	private function short_styles( int $count, int $seed ): array {
		mt_srand( $seed );
		$styles = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$styles[] = sprintf( self::SHORT_STYLE, substr( md5( (string) mt_rand() ), 0, 6 ) );
		}
		return $styles;
	}

	/**
	 * The inline scripts table, with the prefix.
	 *
	 * @return string
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nunil_inline_scripts';
	}

	/**
	 * The rows with tag v-capt.
	 *
	 * @return array<int, \stdClass>
	 */
	private function report_rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT ID, clustername, whitelist FROM ' . $this->table() . " WHERE tagname = 'v-capt' ORDER BY ID" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Number of samples of the style classifier trained from the database.
	 *
	 * @return int
	 */
	private function style_training_samples(): int {
		wp_cache_flush();
		$classifier = ( new \Rubix\ML\Classifiers\Nunil_Knn_Trainer( 'style' ) )->get_trained( false );
		$property   = new ReflectionProperty( \Rubix\ML\Classifiers\KNearestNeighbors::class, 'samples' );
		nunil_test_accessible( $property );
		return count( (array) $property->getValue( $classifier ) );
	}

	public function test_report_samples_are_saved_as_not_whitelisted_rows(): void {
		$this->send_reports( $this->short_styles( 3, 1 ) );
		$rows = $this->report_rows();
		$this->assertCount( 3, $rows );
		foreach ( $rows as $row ) {
			$this->assertSame( '0', (string) $row->whitelist );
			$this->assertSame( 'Unclustered', $row->clustername );
		}
	}

	public function test_not_whitelisted_report_rows_do_not_train_the_classifier(): void {
		$before = $this->style_training_samples();
		$this->send_reports( $this->short_styles( 50, 2 ) );
		$this->assertCount( 50, $this->report_rows() );
		$this->assertSame( $before, $this->style_training_samples(), 'Reports sent by anyone must not change the classifier' );

		\NUNIL\Nunil_Lib_Db::whitelist( $this->table(), (string) $this->report_rows()[0]->ID, true );
		$this->assertSame( $before + 1, $this->style_training_samples(), 'An approved report row is a training sample' );
	}

	/**
	 * Whitelists by cluster a new variant of a whitelisted cluster of short styles.
	 *
	 * @param int $reports Reports with styles of the same kind sent before.
	 * @return mixed
	 */
	private function variant_of_short_cluster( int $reports ) {
		foreach ( $this->short_styles( 6, 3 ) as $style ) {
			$id = \NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'style-src', 'style', $style, false, false );
			\NUNIL\Nunil_Lib_Db::update_cluster(
				'inline_scripts',
				array(
					'clustername' => 'Cl_short',
					'whitelist'   => 1,
				),
				array( 'ID' => $id )
			);
		}
		if ( $reports > 0 ) {
			$this->send_reports( $this->short_styles( $reports, 4 ) );
		}
		Nunil_Bench_Runner::delete_models();
		wp_cache_flush();

		$dom    = new \NUNIL\Nunil_Manipulate_DOM();
		$method = new ReflectionMethod( $dom, 'check_cluster_whitelist' );
		nunil_test_accessible( $method );
		$digest = ( new \Beager\Nilsimsa( sprintf( self::SHORT_STYLE, 'a1b2c3' ) ) )->hexDigest();
		return $method->invoke( $dom, $digest, 'style', null );
	}

	public function test_variant_of_short_cluster_is_whitelisted_without_reports(): void {
		$this->assertNotFalse( $this->variant_of_short_cluster( 0 ) );
	}

	public function test_reports_do_not_hide_a_whitelisted_cluster(): void {
		$this->assertNotFalse( $this->variant_of_short_cluster( 60 ), 'A new variant of the whitelisted cluster must still be whitelisted' );
	}

	public function test_clustering_leaves_out_the_not_whitelisted_report_rows(): void {
		$this->send_reports( $this->short_styles( 10, 5 ) );
		$rows = $this->report_rows();
		// Rows put in a cluster by a previous clustering (until 1.3.x).
		\NUNIL\Nunil_Lib_Db::update_cluster( 'inline_scripts', array( 'clustername' => 'Cl_old' ), array( 'tagname' => 'v-capt' ) );
		\NUNIL\Nunil_Lib_Db::whitelist( $this->table(), (string) $rows[0]->ID, true );

		\NUNIL\Nunil_Clustering::cluster_by_dbscan();

		foreach ( $this->report_rows() as $index => $row ) {
			if ( 0 === $index ) {
				$this->assertSame( '1', (string) $row->whitelist );
			} else {
				$this->assertSame( '0', (string) $row->whitelist, 'Clustering must not approve report rows' );
				$this->assertSame( 'Unclustered', $row->clustername );
			}
		}
	}

	public function test_approving_a_report_row_approves_only_that_row(): void {
		$this->send_reports( $this->short_styles( 5, 6 ) );
		\NUNIL\Nunil_Lib_Db::update_cluster( 'inline_scripts', array( 'clustername' => 'Cl_old' ), array( 'tagname' => 'v-capt' ) );
		$rows = $this->report_rows();

		\NUNIL\Nunil_Lib_Db::whitelist( $this->table(), (string) $rows[2]->ID, true );

		foreach ( $this->report_rows() as $index => $row ) {
			$this->assertSame( 2 === $index ? '1' : '0', (string) $row->whitelist );
		}
	}

	public function test_update_from_1_3_resets_the_clusters_of_report_rows(): void {
		$this->send_reports( $this->short_styles( 4, 7 ) );
		\NUNIL\Nunil_Lib_Db::update_cluster( 'inline_scripts', array( 'clustername' => 'Cl_old' ), array( 'tagname' => 'v-capt' ) );
		$mtimes                   = (array) get_option( 'no-unsafe-inline-dbtables-mtime', array() );
		$mtimes['inline_scripts'] = 1;
		update_option( 'no-unsafe-inline-dbtables-mtime', $mtimes );

		$admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION, array() );
		$admin->alter_database( '1.4.0', '1.3.1' );

		foreach ( $this->report_rows() as $row ) {
			$this->assertSame( 'Unclustered', $row->clustername );
		}
		$mtimes = (array) get_option( 'no-unsafe-inline-dbtables-mtime' );
		$this->assertGreaterThan( 1, $mtimes['inline_scripts'], 'The persistent models are trained again' );
	}

	public function test_the_models_are_not_trained_again_if_no_report_row_changes(): void {
		$this->send_reports( $this->short_styles( 4, 7 ) );
		$mtimes                   = (array) get_option( 'no-unsafe-inline-dbtables-mtime', array() );
		$mtimes['inline_scripts'] = 1;
		update_option( 'no-unsafe-inline-dbtables-mtime', $mtimes );

		// The routines of 1.4.0 run again from 1.4.0-dev to 1.4.0: the report rows are already unclustered.
		$admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION, array() );
		$admin->alter_database( '1.4.0', '1.4.0-dev' );

		$mtimes = (array) get_option( 'no-unsafe-inline-dbtables-mtime' );
		$this->assertSame( 1, $mtimes['inline_scripts'], 'Until 1.4.0-dev the persistent models were trained again for nothing' );
	}
}
