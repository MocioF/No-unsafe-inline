<?php declare(strict_types=1);
/**
 * Golden master of the output of the plugin.
 *
 * For every benchmark scenario, the hash of the manipulated HTML and of the CSP header
 * has to be equal to the one recorded in tests/benchmark/golden/<dom method>.json.
 * Changes made only for performance must keep it green; changes that modify the output
 * on purpose regenerate it, in a dedicated commit:
 *
 *   NUNIL_UPDATE_GOLDEN=1 vendor/bin/phpunit --group golden-master
 *
 * The output depends on the HTML parser in use, so there is a file for each parser.
 * The group is excluded from the default test suite because it is slow.
 *
 * @group golden-master
 */
final class Nunil_Golden_MasterTest extends \WP_UnitTestCase {

	/**
	 * Recorded hashes, by scenario.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $golden = array();

	/**
	 * Hashes produced by this run, by scenario.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $produced = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
		$file = self::golden_file();
		if ( is_readable( $file ) ) {
			self::$golden = (array) json_decode( (string) file_get_contents( $file ), true );
		}
	}

	public static function tear_down_after_class(): void {
		if ( '1' === getenv( 'NUNIL_UPDATE_GOLDEN' ) && ! empty( self::$produced ) ) {
			$golden = array_merge( self::$golden, self::$produced );
			ksort( $golden );
			$file = self::golden_file();
			if ( ! is_dir( dirname( $file ) ) ) {
				mkdir( dirname( $file ), 0777, true );
			}
			file_put_contents( $file, wp_json_encode( $golden, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
		}
		parent::tear_down_after_class();
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Returns the file of the golden master for the HTML parser in use.
	 *
	 * @return string
	 */
	private static function golden_file(): string {
		return __DIR__ . '/benchmark/golden/' . Nunil_Bench_Runner::dom_method() . '.json';
	}

	public function scenarioProvider(): array {
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
		$data = array();
		foreach ( Nunil_Bench_Runner::scenarios() as $key => $scenario ) {
			$data[ $key ] = array( $key, $scenario );
		}
		return $data;
	}

	/**
	 * @dataProvider scenarioProvider
	 */
	public function testOutputIsUnchanged( string $key, array $scenario ): void {
		$runner = new Nunil_Bench_Runner();
		$runner->hook( true );
		$run = $runner->run_scenario( $scenario );

		$produced = array(
			'html_sha256' => hash( 'sha256', $run['html'] ),
			'csp_sha256'  => hash( 'sha256', $run['csp'] ),
		);
		self::$produced[ $key ] = $produced;

		if ( '1' === getenv( 'NUNIL_UPDATE_GOLDEN' ) ) {
			$this->assertNotEmpty( $run['csp'] );
			return;
		}
		if ( ! isset( self::$golden[ $key ] ) ) {
			$this->markTestSkipped( 'No golden master for this scenario and this HTML parser: run with NUNIL_UPDATE_GOLDEN=1 on the baseline.' );
		}
		$this->assertSame( self::$golden[ $key ], $produced );
	}
}
