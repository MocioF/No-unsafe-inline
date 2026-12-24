<?php
/**
 * K Nearest Neighbors Trainer
 *
 * This class is used to train models used by No unsafe-inline.
 * This implements model persistence and online (with partial method) training
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.2.0
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound
namespace Rubix\ML\Classifiers;

use Rubix\ML\Classifiers\KNearestNeighbors;
use Rubix\ML\Persisters\Filesystem;
use Rubix\ML\Serializers\Nunil_RBX;
use Rubix\ML\Serializers\Serializer;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Lib_Utils as Utils;
use NUNIL\Nunil_Global_Settings;
use NUNIL\Nunil_Exception;

/**
 * Class used to train AI models used by No unsafe-inline
 *
 * @package No_unsafe-inline
 * @since   1.2.0
 */
class Nunil_Knn_Trainer {

	/**
	 * The model type.
	 *
	 * @since  1.2.0
	 * @access private
	 * @var    string A string identificates the model.
	 */
	private $model_type;

	/**
	 * The full file name to save persistent model
	 *
	 * @since 1.2.0
	 * @access private
	 * @var string The file name
	 */
	private $rbx_file_name;

	/**
	 * Possible model types used
	 *
	 * @var array<string>
	 */
	private $model_types = array(
		'script',
		'style',
		'event',
	);

	/**
	 * The size of the chunk of lines used for each partial train
	 *
	 * @since 1.2.0
	 * @access private
	 * @var int<1, max>
	 */
	private $array_page_size = 50;

	/**
	 * Results retrived from Database
	 *
	 * @since 1.2.0
	 * @access private
	 * @var array<\stdClass>|null
	 */
	private $raw_db_results;

	/**
	 * Filtered DB rows used to train models
	 *
	 * @since 1.2.0
	 * @access private
	 * @var array<\stdClass>|null
	 */
	private $filtered_db_results;

	/**
	 * Global Settings
	 *
	 * @var \NUNIL\Nunil_Global_Settings
	 */
	private $gls;

	/**
	 * True if WP can write to fylesystem and use persistent for AI classifier
	 *
	 * @var bool
	 */
	private bool $can_use_persistent;

	/**
	 * Classifier
	 *
	 * @since 1.2.0
	 * @access private
	 * @var \Rubix\ML\Classifiers\KNearestNeighbors $classifier The KNearestNeighbors Classifier trained.
	 */
	public KNearestNeighbors $classifier;

	/**
	 * The object serializer.
	 *
	 * @var Serializer
	 */
	private Serializer $serializer;

	/**
	 * Trainers whose persistent model has to be trained again and saved at the end of the request
	 *
	 * @since 1.4.0
	 * @var array<string, Nunil_Knn_Trainer>
	 */
	private static $pending_saves = array();

	/**
	 * The persister object
	 *
	 * @var \Rubix\ML\Persisters\Filesystem
	 */
	private $persister;

	/**
	 * Class constructor
	 *
	 * @param string $model_type The model type.
	 */
	public function __construct( $model_type = 'script' ) {
		if ( in_array( $model_type, $this->model_types, true ) ) {
			$this->model_type = $model_type;
		} else {
			$this->model_type = 'script';
		}
		$this->get_gls();
		$this->set_page_size( $this->gls->knn_train_batch_size );
		$this->can_use_persistent = $this->check_write_permission();
		$this->set_persister();
	}

	/**
	 * Set the persister
	 *
	 * @return void
	 */
	private function set_persister() {
		$this->set_rbx_file_name();
		$this->persister = new Filesystem( $this->rbx_file_name, false );
	}

	/**
	 * Sets the max numerosity of each partial dataset used in training extimators
	 *
	 * @param int $page_size The size of each chunk of the rows array used in array_chunk.
	 * @return void
	 */
	public function set_page_size( $page_size = 150 ) {
		if ( 1 < $page_size ) {
			$this->array_page_size = $page_size;
		}
	}

	/**
	 * Check if WP can write to filesystem
	 *
	 * @return bool
	 */
	private function check_write_permission() {
		$write_permission = $this->create_path() && wp_is_writable( $this->persistent_files_basename() );
		if ( false === $write_permission ) {
			$message = sprintf(
				// translators: %s is a directory path.
				esc_html__( 'AI estimators cannot be persistent because %s is unwritable by PHP.', 'no-unsafe-inline' ),
				$this->persistent_files_basename()
			);
			Log::info( $message );
		}
		return $write_permission;
	}


	/**
	 * Creates the path and returns true if it is created
	 *
	 * @return bool
	 */
	private function create_path() {
		return wp_mkdir_p( $this->persistent_files_basename() );
	}

	/**
	 * Returns basename of persistent files
	 *
	 * @return string
	 */
	private function persistent_files_basename() {
		$persistents_dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'no-unsafe-inline';
		if ( is_multisite() ) {
			$persistents_dir .= '/' . strval( get_current_blog_id() );
		}
		return $persistents_dir;
	}

	/**
	 * Sets the name of the file used to store serialized results
	 *
	 * @return void
	 */
	private function set_rbx_file_name() {
		$this->rbx_file_name = $this->persistent_files_basename() . '/nunil_' . $this->model_type . '.rbx';
	}

	/**
	 * Sets the gls property with global settings values.
	 *
	 * @return void
	 */
	private function get_gls() {
		$this->gls = new Nunil_Global_Settings();
	}

	/**
	 * Check for cached results and sets $raw_db_results
	 *
	 * @return void
	 */
	private function set_raw_db_results() {
		switch ( $this->model_type ) {
			case 'event':
				$db_rows = self::get_db_rows( 'events_rows' );
				break;
			default:
				$db_rows = self::get_db_rows( 'inline_rows' );
		}
		if ( is_array( $db_rows ) ) {
			$this->raw_db_results = $db_rows;
		}
	}

	/**
	 * Sets filtered db results
	 * Values of style and script tags are in the same table.
	 *
	 * @return void
	 */
	private function set_filtered_db_results() {
		$this->filtered_db_results = is_array( $this->raw_db_results ) ? self::training_rows( $this->model_type, $this->raw_db_results ) : array();
	}

	/**
	 * The rows of the database used to train a model
	 *
	 * Also used by the test of the classifiers, so that it tests the same samples.
	 *
	 * @since 1.4.0
	 * @param string           $model_type One of 'script', 'style', 'event'.
	 * @param array<\stdClass> $rows       The rows of inline_scripts or event_handlers.
	 * @return array<\stdClass>
	 */
	public static function training_rows( $model_type, $rows ) {
		$training = array();
		foreach ( $rows as $row ) {
			if ( ! self::is_training_row( $row ) ) {
				continue;
			}
			if ( 'event' === $model_type || ( isset( $row->directive ) && str_replace( '-src', '', Utils::safe_strval( $row->directive ) ) === $model_type ) ) {
				$training[] = $row;
			}
		}
		return $training;
	}

	/**
	 * True if a row of the database can be used to train the classifiers
	 *
	 * The rows added by the CSP violation reports (tag v-capt) are used only after they have
	 * been whitelisted: the endpoint of the reports is public while capture is enabled, and
	 * many samples sent by anyone near a whitelisted cluster would change the label predicted
	 * for its new variants (and so block them). Until 1.3.x every row was used.
	 *
	 * @since 1.4.0
	 * @param \stdClass $row A row of inline_scripts or event_handlers.
	 * @return bool
	 */
	public static function is_training_row( $row ) {
		return ! ( isset( $row->tagname ) && 'v-capt' === $row->tagname && 1 !== Utils::safe_intval( $row->whitelist ?? 0 ) );
	}

	/**
	 * Sets the $classifier property
	 *
	 * @return void
	 */
	private function set_classifier() {
		$k_param    = 'event' === $this->model_type ? $this->gls->knn_k_evh : $this->gls->knn_k_inl;
		$classifier = new KNearestNeighbors( $k_param, true, new Nunil_Hamming_Distance() );

		$this->classifier = $classifier;
	}

	/**
	 * Saves a trained classifier on filesystem
	 *
	 * @return void
	 * @throws Nunil_Exception Internally, when serialization or saving fails; it is caught and logged.
	 */
	public function save_trained() {
		$this->train_classifier();
		$this->serializer = new Nunil_RBX();
		try {
			try {
				$encoding = $this->serializer->serialize( $this->classifier );
			} catch ( \Exception $e ) {
				throw new Nunil_Exception( esc_html__( 'Error serializing RBX file: ', 'no-unsafe-inline' ) . $e->getMessage(), 3051, 3 );
			}
			try {
				$this->write_persistent( $encoding );
			} catch ( \Exception $e ) {
				throw new Nunil_Exception( esc_html__( 'Error saving RBX file: ', 'no-unsafe-inline' ) . $e->getMessage(), 3052, 3 );
			}
			/**
			 * Fires after a trained classifier has been saved on filesystem.
			 *
			 * Used by the benchmarks to count the writes of the persistent models.
			 *
			 * @since 1.3.1
			 * @param string $model_type One of 'script', 'style', 'event'.
			 */
			do_action( 'no_unsafe_inline_knn_model_saved', $this->model_type );
		} catch ( Nunil_Exception $ex ) {
			$ex->logexception();
		}
	}

	/**
	 * Train a non persistent classifier
	 *
	 * @return void
	 */
	private function train_classifier() {
		$this->set_raw_db_results();
		$this->set_filtered_db_results();
		$this->set_classifier();

		if ( ! is_null( $this->filtered_db_results ) ) {
			$chunked_array = array_chunk( $this->filtered_db_results, $this->array_page_size, false );

			foreach ( $chunked_array as $key => $chunk ) {
				$samples = array();
				$labels  = array();
				foreach ( $chunk as $row ) {
					$samples[] = array( $row->nilsimsa );
					if ( 'event' === $this->model_type ) {
						$labels[] = $row->event_attribute . '#' . $row->clustername;
					} else {
						$labels[] = $row->clustername;
					}
				}
				$partial_dataset = new Labeled( $samples, $labels );
				if ( 0 === $key ) {
					$this->classifier->train( $partial_dataset );
				} else {
					$this->classifier->partial( $partial_dataset );
				}
			}
		}
	}

	/**
	 * Returns a trained estimator loading a persistable
	 *
	 * @return \Rubix\ML\Classifiers\KNearestNeighbors|false
	 * @throws Nunil_Exception Internally, when loading or deserialization fails; it is caught and logged.
	 */
	private function get_persistent() {
		try {
			try {
				$encoding = $this->persister->load();
			} catch ( \Exception $e ) {
				throw new Nunil_Exception( esc_html__( 'Error loading RBX file: ', 'no-unsafe-inline' ) . $this->persister . ' - ' . $e->getMessage(), 3053, 3 );
			}
			$this->serializer = new Nunil_RBX();
			try {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$persistable = $this->serializer->deserialize( $encoding );
			} catch ( \Exception $e ) {
				throw new Nunil_Exception( esc_html__( 'Error deserializing RBX file: ', 'no-unsafe-inline' ) . $this->persister . ' - ' . $e->getMessage(), 3054, 3 );
			}
		} catch ( Nunil_Exception $ex ) {
			$ex->logexception();
		}
		if ( isset( $persistable ) && $persistable instanceof \Rubix\ML\Classifiers\KNearestNeighbors ) {
			return $persistable;
		} else {
			return false;
		}
	}

	/**
	 * Return a trained classifier
	 *
	 * @param bool $try_persistent If set to false, trains a non persistent classifier.
	 * @return \Rubix\ML\Classifiers\KNearestNeighbors
	 */
	public function get_trained( $try_persistent = true ) {
		if ( true === $try_persistent && $this->can_use_persistent ) {
			if (
				! file_exists( $this->rbx_file_name ) ||
				$this->get_persister_time() < $this->get_last_update_table_time()
				) {
				$this->save_trained();
			}
			$persistable = $this->get_persistent();
			if ( false !== $persistable ) {
				return $persistable;
			}
		}
		$this->train_classifier();
		return $this->classifier;
	}

	/**
	 * Schedules the update of the persistent model after a new sample has been added to the database
	 *
	 * The sample is already in the database (inserted by the caller): the persistent model is
	 * trained again from the database and saved once, at the end of the request, for every
	 * model updated during the request (see save_pending_models()). Before 1.4.0 the model was
	 * trained twice and saved for every new sample; the model saved at the end of the request
	 * is the same, because every save trained the model again from all the rows of the table.
	 * Models in use in the current request are not changed.
	 *
	 * @since 1.0.0
	 * @since 1.4.0 The model is saved at the end of the request.
	 * @param string $sample The new sample (nilsimsa digest), already saved in the database.
	 * @param string $label  The label of the new sample.
	 * @return void
	 */
	public function update( $sample, $label ) {
		if ( ! $this->can_use_persistent ) {
			// Without persistent models every request trains the classifiers from the database.
			return;
		}
		self::$pending_saves[ $this->model_type ] = $this;
		if ( false === has_action( 'shutdown', array( self::class, 'save_pending_models' ) ) ) {
			// When update() runs in the deferred jobs (Fibers), shutdown is already running:
			// a later priority still runs in this request.
			add_action( 'shutdown', array( self::class, 'save_pending_models' ), PHP_INT_MAX );
		}
	}

	/**
	 * Trains again from the database and saves the persistent models updated in the request
	 *
	 * Hooked to shutdown, after the deferred jobs, by update(). Each model is saved once.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function save_pending_models() {
		$pending             = self::$pending_saves;
		self::$pending_saves = array();
		foreach ( $pending as $trainer ) {
			$trainer->save_trained();
		}
	}

	/**
	 * Writes an encoded model to the persistent file
	 *
	 * The model is written to a temporary file in the same folder, then renamed: a request that
	 * loads the model never reads a file written in part. If the rename fails, the file is
	 * written in place by the persister.
	 *
	 * @since 1.4.0
	 * @param \Rubix\ML\Encoding $encoding The encoded model.
	 * @return void
	 * @throws \RuntimeException If the persister cannot write the file.
	 */
	private function write_persistent( $encoding ) {
		if ( 0 < $encoding->bytes() ) {
			$tmp = $this->rbx_file_name . '.' . uniqid( '', true ) . '.tmp';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false !== file_put_contents( $tmp, $encoding->data(), LOCK_EX ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
				if ( @rename( $tmp, $this->rbx_file_name ) ) {
					return;
				}
			}
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
		}
		$this->persister->save( $encoding );
	}


	/**
	 * Returns the time when the content of the persister file was changed
	 *
	 * This returns false on failure.
	 *
	 * @return int|false
	 */
	private function get_persister_time() {
		return filemtime( $this->rbx_file_name );
	}

	/**
	 * Returns the time when the db table was last updated
	 *
	 * Returns false if the option is not set.
	 *
	 * @return int|bool
	 */
	private function get_last_update_table_time() {
		$nunil_lm_opt = 'no-unsafe-inline-dbtables-mtime';
		if ( 'event' === $this->model_type ) {
			$table = 'event_handlers';
		} else {
			$table = 'inline_scripts';
		}
		$wp_option = get_option( $nunil_lm_opt );
		if ( is_array( $wp_option ) && array_key_exists( $table, $wp_option ) ) {
			return Utils::safe_intval( $wp_option[ $table ] );
		} else {
			return false;
		}
	}

	/**
	 * Sets DB results in cache and returns DB results
	 *
	 * @param string $cache_key The cache key used to store db results.
	 * @return array<\stdClass>|null
	 */
	public static function get_db_rows( $cache_key ) {
		$gls         = new Nunil_Global_Settings();
		$tools       = (array) get_option( 'no-unsafe-inline-tools' );
		$cache_group = 'no-unsafe-inline';
		$expire_secs = $gls->expire_secs[ $cache_key ];
		/**
		 * When capturing is enabled with a protection policy enabled or in test, we need NOT to
		 * use cache to avoid not upgrading clusternames dinamically
		 */
		if ( 1 === $tools['capture_enabled'] ) {
			wp_cache_delete( $cache_key, $cache_group );
		}
		$db_rows = wp_cache_get( $cache_key, $cache_group );
		if ( false === $db_rows ) {
			$method  = 'get_' . $cache_key;
			$db_rows = DB::$method();
			wp_cache_set( $cache_key, $db_rows, $cache_group, $expire_secs );
		}
		return $db_rows;
	}
}
