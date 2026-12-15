<?php
/**
 * Splits the time of the pipeline in phases, for the benchmark scenarios.
 *
 * Usage:
 *   WP_TESTS_DIR=/path/to/wordpress-tests-lib php tests/benchmark/profile-phases.php [--filter=<substring>] [--runs=<n>]
 *
 * For every scenario (default: the scenarios without capture) and for every run:
 * - the whole request is measured as in PipelineBench (Nunil_Bench_Runner::run());
 * - the manipulation is repeated with the same data, measuring its phases: construction
 *   (rows of the database and models), parsing of the page, manipulation and, inside the
 *   manipulation, the time spent in predict() of the classifiers.
 * The time spent in predict() (since 1.4.0 in Nunil_Knn_Predictor::predict_label()) is measured
 * wrapping the classifiers: the code of the plugin does not change. The median of the runs is printed (milliseconds).
 *
 * The times are indicative: use PHPBench (make bench) to compare versions.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, WordPress.Security.EscapeOutput

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$nunil_args = getopt( '', array( 'filter::', 'runs::' ) );
$nunil_runs = isset( $nunil_args['runs'] ) ? max( 1, (int) $nunil_args['runs'] ) : 5;

require __DIR__ . '/bootstrap.php';

/**
 * Wraps a classifier and measures the time spent in predict().
 */
final class Nunil_Timed_Classifier {

	/**
	 * Nanoseconds spent in predict(), for all the wrapped classifiers.
	 *
	 * @var int
	 */
	public static $ns = 0;

	/**
	 * Calls of predict().
	 *
	 * @var int
	 */
	public static $calls = 0;

	/**
	 * The wrapped classifier.
	 *
	 * @var object
	 */
	private $inner;

	/**
	 * Constructor.
	 *
	 * @param object $inner The wrapped classifier.
	 */
	public function __construct( $inner ) {
		$this->inner = $inner;
	}

	/**
	 * Measures predict().
	 *
	 * @param mixed $dataset The dataset.
	 * @return mixed
	 */
	public function predict( $dataset ) {
		$start = hrtime( true );
		if ( class_exists( '\\Rubix\\ML\\Classifiers\\Nunil_Knn_Predictor' ) ) {
			// Since 1.4.0 the plugin classifies through Nunil_Knn_Predictor, which calls predict()
			// only for objects that are not KNearestNeighbors, like this wrapper.
			$result = array();
			foreach ( $dataset->samples() as $sample ) {
				$result[] = \Rubix\ML\Classifiers\Nunil_Knn_Predictor::predict_label( $this->inner, (string) $sample[0] );
			}
		} else {
			$result = $this->inner->predict( $dataset );
		}
		self::$ns     += hrtime( true ) - $start;
		self::$calls  += 1;
		return $result;
	}

	/**
	 * Any other method.
	 *
	 * @param string       $name The method.
	 * @param array<mixed> $args The arguments.
	 * @return mixed
	 */
	public function __call( $name, $args ) {
		return $this->inner->$name( ...$args );
	}
}

/**
 * Median of a list of numbers.
 *
 * @param array<float> $values The values.
 * @return float
 */
function nunil_median( array $values ) {
	sort( $values );
	$n = count( $values );
	return 0 === $n % 2 ? ( $values[ $n / 2 - 1 ] + $values[ $n / 2 ] ) / 2 : $values[ intdiv( $n, 2 ) ];
}

$nunil_runner = new Nunil_Bench_Runner();
$nunil_runner->hook( true );
$nunil_filter = ! empty( $nunil_args['filter'] ) ? (string) $nunil_args['filter'] : null;

printf( "PHP %s, parser %s, %d runs per scenario (median, ms)\n\n", PHP_VERSION, Nunil_Bench_Runner::dom_method(), $nunil_runs );
printf( "%-36s %8s | %8s %8s %8s %8s %7s %7s\n", 'scenario', 'request', 'constr.', 'parse', 'manip.', 'predict', 'calls', 'pred.%' );

foreach ( Nunil_Bench_Runner::scenarios() as $nunil_key => $nunil_scenario ) {
	if ( null === $nunil_filter ? false !== strpos( $nunil_key, 'capture' ) : false === strpos( $nunil_key, $nunil_filter ) ) {
		continue;
	}
	$nunil_html  = Nunil_Bench_Fixtures::html( $nunil_scenario['page'], $nunil_scenario['db'] );
	$nunil_times = array();
	for ( $nunil_i = 0; $nunil_i < $nunil_runs; $nunil_i++ ) {
		// Whole request, as PipelineBench.
		$nunil_runner->prepare_scenario( $nunil_scenario );
		$nunil_request = $nunil_runner->run( $nunil_html )['time_ms'];

		// Phases of the manipulation, on the same data.
		$nunil_runner->prepare_scenario( $nunil_scenario );
		wp_cache_flush();
		$GLOBALS['nunil_fibers']         = array();
		Nunil_Timed_Classifier::$ns    = 0;
		Nunil_Timed_Classifier::$calls = 0;

		$nunil_t0  = hrtime( true );
		$nunil_dom = new \NUNIL\Nunil_Manipulate_DOM();
		$nunil_t1  = hrtime( true );
		foreach ( array( 'inline_scripts_classifier', 'internal_css_classifier', 'event_handlers_classifier' ) as $nunil_property ) {
			$nunil_reflection = new ReflectionProperty( $nunil_dom, $nunil_property );
			nunil_test_accessible( $nunil_reflection );
			$nunil_classifier = $nunil_reflection->getValue( $nunil_dom );
			if ( is_object( $nunil_classifier ) ) {
				$nunil_reflection->setValue( $nunil_dom, new Nunil_Timed_Classifier( $nunil_classifier ) );
			}
		}
		$nunil_t2 = hrtime( true );
		$nunil_dom->load_html( $nunil_html );
		$nunil_t3 = hrtime( true );
		$nunil_dom->get_local_csp();
		$nunil_dom->get_manipulated();
		$nunil_t4 = hrtime( true );

		$nunil_times['request'][] = $nunil_request;
		$nunil_times['constr'][]  = ( $nunil_t1 - $nunil_t0 ) / 1e6;
		$nunil_times['parse'][]   = ( $nunil_t3 - $nunil_t2 ) / 1e6;
		$nunil_times['manip'][]   = ( $nunil_t4 - $nunil_t3 ) / 1e6;
		$nunil_times['predict'][] = Nunil_Timed_Classifier::$ns / 1e6;
		$nunil_times['calls'][]   = Nunil_Timed_Classifier::$calls;
	}
	$nunil_m = array_map( 'nunil_median', $nunil_times );
	printf(
		"%-36s %8.1f | %8.1f %8.1f %8.1f %8.1f %7d %6.0f%%\n",
		$nunil_key,
		$nunil_m['request'],
		$nunil_m['constr'],
		$nunil_m['parse'],
		$nunil_m['manip'],
		$nunil_m['predict'],
		$nunil_m['calls'],
		100 * $nunil_m['predict'] / $nunil_m['request']
	);
}
