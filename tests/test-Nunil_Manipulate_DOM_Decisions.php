<?php declare(strict_types=1);
/**
 * Decisions taken once for each distinct content (Nunil_Manipulate_DOM::decide()).
 *
 * Since 1.4.0 a content repeated in the page (inline script, event handler, style attribute)
 * is hashed and classified once; every occurrence is still allowed or blocked, and a content
 * whitelisted by cluster is queued to be added to the database once for each row.
 */
final class Nunil_Manipulate_DOM_DecisionsTest extends \WP_UnitTestCase {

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
	 * Manipulates a page.
	 *
	 * @param string $body The content of the body.
	 * @return array{dom: \NUNIL\Nunil_Manipulate_DOM, html: string}
	 */
	private function manipulate( string $body ): array {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body>' . $body . '</body></html>' );
		$html = (string) $dom->get_manipulated();
		return array(
			'dom'  => $dom,
			'html' => $html,
		);
	}

	/**
	 * Number of decisions taken.
	 *
	 * @param \NUNIL\Nunil_Manipulate_DOM $dom The object under test.
	 * @return int
	 */
	private function decisions( $dom ): int {
		$property = new ReflectionProperty( $dom, 'decisions' );
		nunil_test_accessible( $property );
		return count( (array) $property->getValue( $dom ) );
	}

	/**
	 * Number of rows queued to be added to the database (whitelisted by cluster).
	 *
	 * @param \NUNIL\Nunil_Manipulate_DOM $dom The object under test.
	 * @return int
	 */
	private function queued_inserts( $dom ): int {
		$property = new ReflectionProperty( $dom, 'queued_inserts' );
		nunil_test_accessible( $property );
		return count( (array) $property->getValue( $dom ) );
	}

	/**
	 * Number of deferred jobs queued.
	 *
	 * Without Fibers (PHP < 8.1) the jobs run at once and nothing is queued.
	 *
	 * @param int $rows The rows queued: an insertion and a model update for each.
	 * @return int
	 */
	private function expected_jobs( int $rows ): int {
		return class_exists( 'Fiber' ) ? 2 * $rows : 0;
	}

	/**
	 * Number of deferred jobs queued.
	 *
	 * @return int
	 */
	private function jobs(): int {
		global $nunil_fibers;
		return is_array( $nunil_fibers ) ? count( $nunil_fibers ) : 0;
	}

	public function test_repeated_script_whitelisted_by_cluster_is_classified_and_queued_once(): void {
		// Family 1: the token is part of a URL, so the variant is not allowed by its normalized hash.
		$script = sprintf( Nunil_Bench_Fixtures::SCRIPT_FAMILIES[1], 'a1b2c3d4e5' );
		$run    = $this->manipulate( str_repeat( '<script>' . $script . '</script>', 3 ) );

		$this->assertSame( 3, substr_count( $run['html'], '<script nonce=' ), 'Every occurrence is allowed' );
		$this->assertSame( 1, $this->decisions( $run['dom'] ) );
		$this->assertSame( 1, $this->queued_inserts( $run['dom'] ) );
		$this->assertSame( $this->expected_jobs( 1 ), $this->jobs(), 'One insertion and one model update' );
	}

	public function test_repeated_hostile_script_is_blocked_everywhere(): void {
		$run = $this->manipulate( str_repeat( '<script>alert(1)</script>', 3 ) );

		$this->assertSame( 0, substr_count( $run['html'], '<script nonce=' ) );
		$this->assertSame( 3, substr_count( $run['html'], '<script>alert(1)</script>' ) );
		$this->assertSame( 1, $this->decisions( $run['dom'] ) );
		$this->assertSame( 0, $this->jobs() );
	}

	public function test_repeated_event_handler_is_queued_once_for_each_row(): void {
		$handler = esc_attr( sprintf( Nunil_Bench_Fixtures::EVENT_FAMILIES[0], 'a1b2c3d4e5' ) );
		$body    = '<button id="b1" onclick="' . $handler . '">1</button>'
			. '<button id="b2" onclick="' . $handler . '">2</button>'
			. '<button onclick="' . $handler . '">3</button>'
			. '<button onclick="' . $handler . '">4</button>';
		$run     = $this->manipulate( $body );

		$this->assertStringNotContainsString( 'onclick=', $run['html'], 'Every handler is moved to the injected script' );
		$this->assertSame( 4, preg_match_all( '/data-nunil-evh="([0-9a-f]{16}-0)"/', $run['html'] ), 'The four buttons refer to the same handler' );
		$this->assertSame( 1, substr_count( $run['html'], '["click", function' ) );
		$this->assertSame( 1, $this->decisions( $run['dom'] ) );
		// Rows: b1, b2 and the buttons without id (same tagid '').
		$this->assertSame( 3, $this->queued_inserts( $run['dom'] ) );
		$this->assertSame( $this->expected_jobs( 3 ), $this->jobs() );
	}

	public function test_repeated_style_attribute_shares_one_class(): void {
		$run = $this->manipulate( str_repeat( '<div style="display:none">x</div>', 4 ) . '<span style="display:none">y</span>' );

		$this->assertStringNotContainsString( 'style="', $run['html'] );
		// Since 1.4.0 the same style gets the same class and token, and one rule.
		$this->assertSame( 5, preg_match_all( '/class="nunil-fly-([0-9a-f]{16}-0)" data-nunil-ils="\1"/', $run['html'] ) );
		$this->assertSame( 1, substr_count( $run['html'], '.nunil-fly-' ) );
		$this->assertSame( 2, $this->decisions( $run['dom'] ), 'One decision for each tag name' );
	}

	public function test_repeated_script_is_added_to_the_database_once(): void {
		global $wpdb;
		$script = sprintf( Nunil_Bench_Fixtures::SCRIPT_FAMILIES[1], 'a1b2c3d4e5' );
		$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nunil_inline_scripts" );

		$this->manipulate( str_repeat( '<script>' . $script . '</script>', 3 ) );
		global $nunil_fibers;
		foreach ( $nunil_fibers as $fiber ) {
			$fiber->start();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT ID, whitelist FROM {$wpdb->prefix}nunil_inline_scripts WHERE script = %s", $script )
		);
		$this->assertSame( $before + 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nunil_inline_scripts" ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( '1', $rows[0]->whitelist );
	}

	public function test_variant_allowed_by_its_normalized_hash_is_not_queued(): void {
		// Family 0: the token is the whole string of "nonce".
		$script = sprintf( Nunil_Bench_Fixtures::SCRIPT_FAMILIES[0], 'a1b2c3d4e5' );
		$run    = $this->manipulate( str_repeat( '<script>' . $script . '</script>', 3 ) );

		$this->assertSame( 3, substr_count( $run['html'], '<script nonce=' ), 'Every occurrence is allowed' );
		$this->assertSame( 1, $this->decisions( $run['dom'] ) );
		$this->assertSame( 0, $this->queued_inserts( $run['dom'] ), 'Nothing to add: the variant is covered by its row' );
		$this->assertSame( 0, $this->jobs() );
	}
}
