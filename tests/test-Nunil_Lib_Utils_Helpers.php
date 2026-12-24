<?php declare(strict_types=1);
/**
 * Helpers of Nunil_Lib_Utils and the report of the classifiers (Nunil_Classification::test_cases()).
 */
use NUNIL\Nunil_Lib_Utils as Utils;

final class Nunil_Lib_Utils_HelpersTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Values for safe_strval() and safe_intval().
	 *
	 * @return array<string, array{mixed, string, int}>
	 */
	public function values(): array {
		return array(
			'string'  => array( '12abc', '12abc', 12 ),
			'int'     => array( 7, '7', 7 ),
			'float'   => array( 1.5, '1.5', 1 ),
			'true'    => array( true, '1', 1 ),
			'false'   => array( false, '', 0 ),
			'null'    => array( null, '', 0 ),
			'array'   => array( array( 1 ), '', 1 ),
			'empty'   => array( array(), '', 0 ),
			'object'  => array( new \stdClass(), '', 0 ),
			'closure' => array( function () {}, '', 0 ),
		);
	}

	/**
	 * A string and an int from anything.
	 *
	 * @dataProvider values
	 * @param mixed  $value  The value.
	 * @param string $string The string.
	 * @param int    $int    The int.
	 * @return void
	 */
	public function test_safe_strval_and_safe_intval( $value, string $string, int $int ): void {
		$this->assertSame( $string, Utils::safe_strval( $value ) );
		$this->assertSame( $int, Utils::safe_intval( $value ) );
	}

	/**
	 * Resources whose hashes are used.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public function resources(): array {
		return array(
			'script'          => array( 'script-src', 'script', true ),
			'script-src-elem' => array( 'script-src-elem', 'script', true ),
			'stylesheet'      => array( 'style-src', 'link', true ),
			'worker'          => array( 'worker-src', 'v-capt', true ),
			'script reported' => array( 'script-src', 'v-capt', true ),
			'style reported'  => array( 'style-src', 'v-capt', false ),
			'module preload'  => array( 'script-src', 'link', false ),
			'image'           => array( 'img-src', 'img', false ),
		);
	}

	/**
	 * Hashes needed.
	 *
	 * @dataProvider resources
	 * @param string $directive The directive.
	 * @param string $tagname   The tag.
	 * @param bool   $needed    True if needed.
	 * @return void
	 */
	public function test_is_resource_hash_needed( string $directive, string $tagname, bool $needed ): void {
		$this->assertSame( $needed, Utils::is_resource_hash_needed( $directive, $tagname ) );
	}

	public function test_array_checks(): void {
		$this->assertTrue( Utils::is_array_of_integer_strings( array() ), 'An empty selection' );
		$this->assertFalse( Utils::is_array_of_integer_strings( array( '1', '-1' ) ) );
		$this->assertFalse( Utils::is_array_of_integer_strings( array( '1e3' ) ) );
		$this->assertTrue( Utils::is_one_dimensional_string_array( array( 'a', '' ) ) );
		$this->assertFalse( Utils::is_one_dimensional_string_array( array( 'a', array( 'b' ) ) ) );
		$this->assertFalse( Utils::is_one_dimensional_string_array( array( 1 ) ) );
		$this->assertFalse( Utils::is_one_dimensional_string_array( 'a' ) );
		$this->assertTrue( Utils::is_list_of_std_class( array( new \stdClass(), new \stdClass() ) ) );
		$this->assertTrue( Utils::is_list_of_std_class( array() ) );
		$this->assertFalse( Utils::is_list_of_std_class( array( 1 => new \stdClass() ) ), 'Not a list' );
		$this->assertFalse( Utils::is_list_of_std_class( array( new \stdClass(), array() ) ) );
	}

	public function test_move_array_element(): void {
		$list = array( 'a', 'b', 'c', 'd' );
		Utils::move_array_element( $list, 'c', 0 );
		$this->assertSame( array( 'c', 'a', 'b', 'd' ), $list );
		Utils::move_array_element( $list, 'c', 10 );
		$this->assertSame( array( 'a', 'b', 'd', 'c' ), $list );
		Utils::move_array_element( $list, 'x', 0 );
		$this->assertSame( array( 'a', 'b', 'd', 'c' ), $list, 'A value not in the array' );
		Utils::move_array_element( $list, 'b', -3 );
		$this->assertSame( array( 'b', 'a', 'd', 'c' ), $list );
	}

	public function test_sanitize_text(): void {
		$this->assertSame( 'inline', Utils::sanitize_text( " In<b>line\n" ) );
		$this->assertSame( 'In\'line', Utils::sanitize_text( "In\\'line", false ), 'Unslashed' );
		$this->assertSame( '', Utils::sanitize_text( array( 'x' ) ) );
	}

	public function test_set_last_modified_changes_only_the_table(): void {
		$times = array(
			'event_handlers'   => 1,
			'external_scripts' => 1,
			'inline_scripts'   => 1,
			'logs'             => 1,
			'occurences'       => 1,
		);
		update_option( 'no-unsafe-inline-dbtables-mtime', $times );

		Utils::set_last_modified( 'event_handlers' );
		Utils::set_last_modified( 'unknown' );

		$changed = (array) get_option( 'no-unsafe-inline-dbtables-mtime' );
		$this->assertGreaterThan( 1, $changed['event_handlers'] );
		unset( $changed['event_handlers'], $times['event_handlers'] );
		$this->assertSame( $times, $changed );
	}

	public function test_messages_are_per_user(): void {
		$first  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$second = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $first );
		Utils::show_message( 'Done', 'warning' );
		$this->assertSame(
			array(
				'type'    => 'warning',
				'message' => 'Done',
			),
			get_transient( Utils::message_transient() )
		);

		wp_set_current_user( $second );
		$this->assertFalse( get_transient( Utils::message_transient() ), 'Until 1.3.x one message for the whole site' );

		wp_set_current_user( $first );
		Utils::clean_messages();
		$this->assertFalse( get_transient( Utils::message_transient() ) );
	}

	public function test_set_last_modified_without_the_option(): void {
		delete_option( 'no-unsafe-inline-dbtables-mtime' );
		Utils::set_last_modified( 'event_handlers' );
		$times = (array) get_option( 'no-unsafe-inline-dbtables-mtime' );
		$this->assertGreaterThan( 0, $times['event_handlers'] );
		$this->assertSame( 0, $times['inline_scripts'], 'Until 1.3.x every table: all the models trained again' );
	}

	public function test_the_report_of_the_classifiers(): void {
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		Nunil_Bench_Runner::delete_models();
		try {
			$report = ( new \NUNIL\Nunil_Classification() )->test_cases();
		} finally {
			remove_action( 'shutdown', array( \Rubix\ML\Classifiers\Nunil_Knn_Trainer::class, 'save_pending_models' ), PHP_INT_MAX );
			Nunil_Bench_Runner::delete_models();
		}
		foreach ( array( 'script', 'style', 'event' ) as $model ) {
			$this->assertStringContainsString( '<b>' . $model . '</b>', $report );
		}
		$this->assertSame( 3, substr_count( $report, '<pre><code>' ), 'A report for each classifier' );
		$this->assertSame( 3, substr_count( $report, 'samples of the training set' ) );

		// The same samples used to train each model (until 1.3.x chosen by tag: no style attributes).
		$rows = \Rubix\ML\Classifiers\Nunil_Knn_Trainer::get_db_rows( 'inline_rows' );
		$this->assertIsArray( $rows );
		$styles = count( \Rubix\ML\Classifiers\Nunil_Knn_Trainer::training_rows( 'style', $rows ) );
		$tags   = count(
			array_filter(
				$rows,
				function ( $row ) {
					return 'style' === $row->tagname;
				}
			)
		);
		$this->assertGreaterThan( $tags, $styles, 'The fixtures have style attributes' );
		$this->assertStringContainsString( 'Measured on ' . $styles . ' samples', $report );
		$this->assertStringContainsString( 'accuracy', $report );
	}
}
