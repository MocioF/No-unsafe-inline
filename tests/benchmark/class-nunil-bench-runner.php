<?php
/**
 * Runs the plugin pipeline on a page, as the mu-plugin does, and measures it.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

/**
 * Runs the pipeline and collects counters.
 */
class Nunil_Bench_Runner {

	/**
	 * Counters of the current run.
	 *
	 * @var array<string, int>
	 */
	private $counters = array();

	/**
	 * Counter of the deterministic random values.
	 *
	 * @var int
	 */
	private $nonce_counter = 0;

	/**
	 * The CSP header captured by the filter.
	 *
	 * @var string
	 */
	private $csp = '';

	/**
	 * Whether hooks have been added.
	 *
	 * @var bool
	 */
	private $hooked = false;

	/**
	 * Adds the hooks used to count and to make the output reproducible.
	 *
	 * @param bool $deterministic Whether random values have to be reproducible.
	 * @return void
	 */
	public function hook( $deterministic = true ) {
		if ( $this->hooked ) {
			return;
		}
		$this->hooked = true;

		add_filter( 'query', array( $this, 'count_query' ), PHP_INT_MAX );
		add_filter( 'pre_update_option', array( $this, 'count_option_call' ), 10, 1 );
		add_action( 'updated_option', array( $this, 'count_option' ), 10, 0 );
		add_action( 'added_option', array( $this, 'count_option' ), 10, 0 );
		add_action( 'no_unsafe_inline_knn_model_saved', array( $this, 'count_model_save' ), 10, 0 );
		add_filter( 'nunil_output_csp_headers_header_csp', array( $this, 'capture_csp' ), PHP_INT_MAX );
		if ( $deterministic ) {
			add_filter( 'no_unsafe_inline_generate_nonce', array( $this, 'deterministic_nonce' ) );
		}

		/*
		 * Frozen clock for the modification times of the tables.
		 *
		 * The plugin compares the modification time of the persistent models with the time of the last
		 * change of the tables, both with a resolution of one second: without this, the number of models
		 * saved during a run would depend on how many times the clock crosses a second.
		 * With the frozen clock a model on disk is always up to date, and it is saved only when it
		 * is missing or when the plugin explicitly updates it.
		 */
		add_filter( 'option_no-unsafe-inline-dbtables-mtime', array( $this, 'frozen_mtimes' ) );
		add_filter( 'pre_update_option_no-unsafe-inline-dbtables-mtime', array( $this, 'skip_mtime_update' ), 10, 2 );
	}

	/**
	 * Returns fixed modification times for the tables.
	 *
	 * @return array<string, int>
	 */
	public function frozen_mtimes() {
		return array_fill_keys( array( 'event_handlers', 'external_scripts', 'inline_scripts', 'logs', 'occurences' ), 1000000000 );
	}

	/**
	 * Keeps the frozen modification times.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 * @return mixed
	 */
	public function skip_mtime_update( $value, $old_value ) {
		return $old_value;
	}

	/**
	 * Counts a call to update_option() (the option is written only if the value changes).
	 *
	 * @param mixed $value The new value.
	 * @return mixed
	 */
	public function count_option_call( $value ) {
		$this->inc( 'option_update_calls' );
		return $value;
	}

	/**
	 * Counts a SQL query.
	 *
	 * @param string $query The query.
	 * @return string
	 */
	public function count_query( $query ) {
		global $wpdb;
		$plugin = ( false !== strpos( $query, $wpdb->prefix . 'nunil_' ) );
		if ( 1 === preg_match( '/^\s*(\(\s*)?SELECT/i', $query ) ) {
			$type = 'select';
		} elseif ( 1 === preg_match( '/^\s*(SHOW|DESCRIBE)/i', $query ) ) {
			$type = 'meta';
		} else {
			$type = 'write';
		}
		$key = ( $plugin ? 'sql_plugin_' : 'sql_other_' ) . $type;
		$this->inc( $key );
		return $query;
	}

	/**
	 * Counts a write of an option.
	 *
	 * @return void
	 */
	public function count_option() {
		$this->inc( 'option_writes' );
	}

	/**
	 * Counts a write of a persistent model.
	 *
	 * @return void
	 */
	public function count_model_save() {
		$this->inc( 'model_saves' );
	}

	/**
	 * Captures the CSP header.
	 *
	 * @param string $csp The header.
	 * @return string
	 */
	public function capture_csp( $csp ) {
		$this->csp = $csp;
		return $csp;
	}

	/**
	 * Returns reproducible random values.
	 *
	 * @return string
	 */
	public function deterministic_nonce() {
		++$this->nonce_counter;
		return hash( 'sha256', 'nunil-bench-' . $this->nonce_counter );
	}

	/**
	 * Increments a counter.
	 *
	 * @param string $key The counter.
	 * @return void
	 */
	private function inc( $key ) {
		if ( ! isset( $this->counters[ $key ] ) ) {
			$this->counters[ $key ] = 0;
		}
		++$this->counters[ $key ];
	}

	/**
	 * Empties the cache of the table metadata kept by wpdb.
	 *
	 * Every request is a new PHP process, where wpdb reads the columns of a table before the first
	 * insert in it: the cache is emptied so that every run counts these queries, whatever ran before.
	 *
	 * @return void
	 */
	private function reset_wpdb_column_cache() {
		global $wpdb;
		foreach ( array( 'col_meta', 'table_charset' ) as $name ) {
			$property = new ReflectionProperty( $wpdb, $name );
			nunil_test_accessible( $property );
			$property->setValue( $wpdb, array() );
		}
	}

	/**
	 * Returns the HTML parser used by the plugin (it does not need the options of the plugin).
	 *
	 * @return string
	 */
	public static function dom_method() {
		$capture = new ReflectionClass( '\NUNIL\Nunil_Capture' );
		$method  = $capture->getMethod( 'detect_method' );
		// Private and not static until 1.3.x, the benchmarks run also on older commits.
		if ( $method->isStatic() ) {
			return strval( $method->invoke( null ) );
		}
		nunil_test_accessible( $method );
		return strval( $method->invoke( $capture->newInstanceWithoutConstructor() ) );
	}

	/**
	 * Deletes the persistent models (files .rbx).
	 *
	 * @return void
	 */
	public static function delete_models() {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'no-unsafe-inline';
		if ( is_multisite() ) {
			$dir .= '/' . strval( get_current_blog_id() );
		}
		foreach ( (array) glob( $dir . '/*.rbx' ) as $file ) {
			if ( is_string( $file ) ) {
				unlink( $file );
			}
		}
	}

	/**
	 * Runs the pipeline on a page, as the shutdown callback of the mu-plugin does.
	 *
	 * Object cache is flushed first, to simulate a request on a site without a persistent object cache.
	 *
	 * @param string $html The page.
	 * @return array{html: string, csp: string, counters: array<string, int>, time_ms: float, memory_peak: int}
	 */
	public function run( $html ) {
		global $nunil_csp_meta, $nunil_fibers;

		wp_cache_flush();
		$this->reset_wpdb_column_cache();
		$this->counters      = array();
		$this->nonce_counter = 0;
		$this->csp           = '';
		$nunil_csp_meta      = '';
		$nunil_fibers        = array();
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = '/bench-page/';
		if ( function_exists( 'memory_reset_peak_usage' ) ) {
			memory_reset_peak_usage();
		}

		$start = hrtime( true );

		$public = new \NUNIL\publc\No_Unsafe_Inline_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$output = $public->filter_final_output( $html );
		$public->output_csp_headers( $output );
		$final = $public->filter_manipulated( $output );

		// Deferred jobs, as in the mu-plugin.
		if ( is_array( $nunil_fibers ) ) {
			foreach ( $nunil_fibers as $fiber ) {
				if ( $fiber instanceof \Fiber ) {
					if ( ! $fiber->isStarted() ) {
						$fiber->start();
					}
					if ( $fiber->isSuspended() ) {
						$fiber->resume();
					}
				}
			}
		}
		// Models updated by the deferred jobs, saved at shutdown since 1.4.0.
		if ( method_exists( '\\Rubix\\ML\\Classifiers\\Nunil_Knn_Trainer', 'save_pending_models' ) ) {
			\Rubix\ML\Classifiers\Nunil_Knn_Trainer::save_pending_models();
		}

		$time_ms = ( hrtime( true ) - $start ) / 1e6;

		ksort( $this->counters );
		return array(
			'html'        => $output,
			'final'       => $final,
			'csp'         => $this->csp,
			'counters'    => $this->counters,
			'time_ms'     => $time_ms,
			'memory_peak' => memory_get_peak_usage(),
		);
	}

	/**
	 * Returns the scenarios: fixture × configuration × database size × persistent models.
	 *
	 * Persistent models are used only when capture is disabled; the cold variant (no model on
	 * disk, as after a change of the tables) is measured for protect-nonce only.
	 *
	 * @return array<string, array{page: string, config: string, db: int, models: string}>
	 */
	public static function scenarios() {
		$scenarios = array();
		foreach ( array( 'index_1', 'small', 'medium', 'large' ) as $page ) {
			foreach ( array_keys( Nunil_Bench_Fixtures::CONFIGS ) as $config ) {
				foreach ( array( 300, 2000 ) as $db ) {
					$models = 'protect-nonce' === $config ? array( 'warm', 'cold' ) : array( 'warm' );
					foreach ( $models as $model ) {
						$scenarios[ "$page|$config|$db|$model" ] = array(
							'page'   => $page,
							'config' => $config,
							'db'     => $db,
							'models' => $model,
						);
					}
				}
			}
		}
		return $scenarios;
	}

	/**
	 * Prepares and runs a scenario.
	 *
	 * @param array{page: string, config: string, db: int, models: string} $scenario The scenario.
	 * @return array{html: string, csp: string, counters: array<string, int>, time_ms: float, memory_peak: int}
	 */
	public function run_scenario( $scenario ) {
		$this->prepare_scenario( $scenario );
		return $this->run( Nunil_Bench_Fixtures::html( $scenario['page'], $scenario['db'] ) );
	}

	/**
	 * Prepares a scenario: configuration, database and persistent models.
	 *
	 * @param array{page: string, config: string, db: int, models: string} $scenario The scenario.
	 * @return void
	 */
	public function prepare_scenario( $scenario ) {
		$warm_models = ( 'warm' === $scenario['models'] );
		Nunil_Bench_Fixtures::configure( $scenario['config'] );
		Nunil_Bench_Fixtures::seed_db( $scenario['db'] );
		self::delete_models();
		if ( $warm_models ) {
			foreach ( array( 'script', 'style', 'event' ) as $type ) {
				( new \Rubix\ML\Classifiers\Nunil_Knn_Trainer( $type ) )->save_trained();
			}
		}
	}
}
