<?php
/**
 * Micro benchmarks: the lookups done for every element of a page.
 *
 * They call private methods of Nunil_Manipulate_DOM through reflection: when a method
 * is renamed or its signature changes, adapt the call here and keep the subject name,
 * so that the results remain comparable with --ref.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

/**
 * Lookup benchmarks.
 *
 * @BeforeMethods("set_up")
 * @Revs(5)
 * @Iterations(10)
 * @Warmup(1)
 * @OutputTimeUnit("milliseconds", precision=2)
 */
class LookupBench {

	/**
	 * Number of lookups in each subject.
	 */
	const LOOKUPS = 50;

	/**
	 * The object under test.
	 *
	 * @var \NUNIL\Nunil_Manipulate_DOM
	 */
	private $dom;

	/**
	 * Nilsimsa digests of scripts that are not in the database.
	 *
	 * @var array<int, string>
	 */
	private $unknown_digests = array();

	/**
	 * Hashes of scripts: half in the database, half not.
	 *
	 * @var array<int, array<string, string>>
	 */
	private $hashes = array();

	/**
	 * Absolute URLs of external resources: half whitelisted, half not.
	 *
	 * @var array<int, string>
	 */
	private $urls = array();

	/**
	 * Prepares the database (protection enabled, nonce) and the inputs.
	 *
	 * @param array{db: int} $params Size of the database.
	 * @return void
	 */
	public function set_up( array $params ): void {
		$runner = new Nunil_Bench_Runner();
		$runner->hook( true );
		$runner->prepare_scenario(
			array(
				'page'   => 'small',
				'config' => 'protect-nonce',
				'db'     => $params['db'],
				'models' => 'warm',
			)
		);
		$this->dom = new \NUNIL\Nunil_Manipulate_DOM();

		mt_srand( Nunil_Bench_Fixtures::SEED );
		$rows    = Nunil_Bench_Fixtures::db_rows( $params['db'] );
		$scripts = array_values(
			array_filter(
				$rows['inline'],
				function ( $r ) {
					return 'script' === $r['tagname'];
				}
			)
		);
		for ( $i = 0; $i < self::LOOKUPS; $i++ ) {
			$unknown                 = 'var nunil_lookup_' . $i . ' = ' . mt_rand() . '; document.title = "' . mt_rand() . '";';
			$this->unknown_digests[] = ( new \Beager\Nilsimsa( $unknown ) )->hexDigest();

			$content        = ( 0 === $i % 2 ) ? $scripts[ mt_rand( 0, count( $scripts ) - 1 ) ]['script'] : $unknown;
			$this->hashes[] = array(
				'sha256' => (string) \NUNIL\Nunil_Capture::calculate_hash( 'sha256', $content, true ),
				'sha384' => (string) \NUNIL\Nunil_Capture::calculate_hash( 'sha384', $content, true ),
				'sha512' => (string) \NUNIL\Nunil_Capture::calculate_hash( 'sha512', $content, true ),
				'in_use' => 'sha256',
			);

			$ext          = $rows['externals'][ mt_rand( 0, count( $rows['externals'] ) - 1 ) ];
			$this->urls[] = array( ( 0 === $i % 2 ) ? $ext['src_attrib'] : $ext['src_attrib'] . '&nunil=' . $i, $ext['directive'] );
		}
	}

	/**
	 * Sizes of the database.
	 *
	 * @return Generator<string, array{db: int}>
	 */
	public function provide_db_sizes(): Generator {
		foreach ( array( 300, 2000, 5000 ) as $size ) {
			yield 'db=' . $size => array( 'db' => $size );
		}
	}

	/**
	 * Calls a private method of Nunil_Manipulate_DOM.
	 *
	 * @param string            $name Method name.
	 * @param array<int, mixed> $args Arguments.
	 * @return mixed
	 */
	private function call( $name, $args ) {
		$method = new ReflectionMethod( $this->dom, $name );
		nunil_test_accessible( $method );
		return $method->invokeArgs( $this->dom, $args );
	}

	/**
	 * Classification by cluster of inline scripts that are not in the database.
	 *
	 * @ParamProviders("provide_db_sizes")
	 * @param array{db: int} $params Size of the database.
	 * @return void
	 */
	public function bench_cluster_lookup_unknown_script( array $params ): void {
		foreach ( $this->unknown_digests as $digest ) {
			$this->call( 'check_cluster_whitelist', array( $digest, 'script' ) );
		}
	}

	/**
	 * Lookup by hash of inline scripts (half found).
	 *
	 * @ParamProviders("provide_db_sizes")
	 * @param array{db: int} $params Size of the database.
	 * @return void
	 */
	public function bench_hash_lookup_script( array $params ): void {
		foreach ( $this->hashes as $hashes ) {
			$this->call( 'check_single_whitelist', array( $hashes, 'script' ) );
		}
	}

	/**
	 * Lookup of external resources (half whitelisted).
	 *
	 * @ParamProviders("provide_db_sizes")
	 * @param array{db: int} $params Size of the database.
	 * @return void
	 */
	public function bench_external_lookup( array $params ): void {
		foreach ( $this->urls as $url ) {
			$this->call( 'check_res_wl', $url );
		}
	}
}
