<?php
/**
 * Macro benchmark: the whole pipeline of the plugin on a page (level 2 metrics).
 *
 * Every iteration runs in a new PHP process with a freshly seeded database, as a
 * request on a site without a persistent object cache. Revs are 1 because the
 * pipeline can write to the database (whitelisting by cluster, capture).
 *
 * Select scenarios with --variant, e.g. --variant='large\|protect-nonce'.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

/**
 * Pipeline benchmark.
 *
 * @BeforeMethods("set_up")
 * @Revs(1)
 * @Iterations(15)
 * @OutputTimeUnit("milliseconds", precision=1)
 */
class PipelineBench {

	/**
	 * The runner.
	 *
	 * @var Nunil_Bench_Runner
	 */
	private $runner;

	/**
	 * The page.
	 *
	 * @var string
	 */
	private $html = '';

	/**
	 * Prepares the scenario.
	 *
	 * A small run first loads the classes, so that the measure does not include
	 * the autoloading and the compilation of the plugin files.
	 *
	 * @param array{page: string, config: string, db: int, models: string} $params The scenario.
	 * @return void
	 */
	public function set_up( array $params ): void {
		$this->runner = new Nunil_Bench_Runner();
		$this->runner->hook( true );
		$this->runner->run_scenario(
			array(
				'page'   => 'small',
				'config' => $params['config'],
				'db'     => 300,
				'models' => 'warm',
			)
		);
		$this->runner->prepare_scenario( $params );
		$this->html = Nunil_Bench_Fixtures::html( $params['page'], $params['db'] );
	}

	/**
	 * Returns the scenarios.
	 *
	 * @return Generator<string, array{page: string, config: string, db: int, models: string}>
	 */
	public function provide_scenarios(): Generator {
		foreach ( Nunil_Bench_Runner::scenarios() as $key => $scenario ) {
			yield $key => $scenario;
		}
	}

	/**
	 * The pipeline: filter_final_output, output_csp_headers, meta injector and deferred jobs.
	 *
	 * @ParamProviders("provide_scenarios")
	 * @param array{page: string, config: string, db: int, models: string} $params The scenario.
	 * @return void
	 */
	public function bench_pipeline( array $params ): void {
		$this->runner->run( $this->html );
	}
}
