<?php declare(strict_types=1);
/**
 * Fast prediction of the k-NN classifiers (Rubix\ML\Classifiers\Nunil_Knn_Predictor).
 *
 * The label has to be the one KNearestNeighbors::predict() returns on the whole model, ties
 * included: these tests compare the two on the models of the benchmark fixtures and on models
 * built to have many ties. They are also the guard for updates of Rubix ML: the predictor reads
 * protected properties of KNearestNeighbors and relies on the samples within the k-th smallest
 * distance being enough for predictSample().
 */

use Rubix\ML\Classifiers\KNearestNeighbors;
use Rubix\ML\Classifiers\Nunil_Knn_Predictor;
use Rubix\ML\Classifiers\Nunil_Knn_Trainer;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Datasets\Unlabeled;
use Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance;

final class Nunil_Knn_PredictorTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Nunil_Knn_Predictor::reset();
		mt_srand( 20261213 );
	}

	public function tear_down(): void {
		Nunil_Knn_Predictor::reset();
		parent::tear_down();
	}

	/**
	 * A random digest.
	 *
	 * @return string
	 */
	private static function random_digest(): string {
		$bytes = '';
		for ( $i = 0; $i < 32; $i++ ) {
			$bytes .= chr( mt_rand( 0, 255 ) );
		}
		return bin2hex( $bytes );
	}

	/**
	 * A digest with some bits flipped.
	 *
	 * @param string $digest The digest.
	 * @param int    $bits   Bits to flip.
	 * @return string
	 */
	private static function flip( string $digest, int $bits ): string {
		$bytes = (string) hex2bin( $digest );
		for ( $i = 0; $i < $bits; $i++ ) {
			$p           = mt_rand( 0, 31 );
			$bytes[ $p ] = chr( ord( $bytes[ $p ] ) ^ ( 1 << mt_rand( 0, 7 ) ) );
		}
		return bin2hex( $bytes );
	}

	/**
	 * The label predict() returns on the whole model.
	 *
	 * @param KNearestNeighbors $knn    The classifier.
	 * @param string            $digest The digest.
	 * @return string
	 */
	private static function rubix( KNearestNeighbors $knn, string $digest ): string {
		return (string) $knn->predict( new Unlabeled( array( $digest ) ) )[0];
	}

	/**
	 * A trained classifier.
	 *
	 * @param array<string> $digests The samples.
	 * @param array<string> $labels  The labels.
	 * @param int           $k       Neighbors.
	 * @return KNearestNeighbors
	 */
	private static function knn( array $digests, array $labels, int $k ): KNearestNeighbors {
		$knn = new KNearestNeighbors( $k, true, new Nunil_Hamming_Distance() );
		$knn->train(
			new Labeled(
				array_map(
					function ( $d ) {
						return array( $d );
					},
					$digests
				),
				$labels
			)
		);
		return $knn;
	}

	/**
	 * Asserts that the predictor and predict() give the same label for every query.
	 *
	 * @param KNearestNeighbors $knn     The classifier.
	 * @param array<string>     $queries The digests.
	 * @param string            $message The message.
	 * @return void
	 */
	private function assert_same_labels( KNearestNeighbors $knn, array $queries, string $message ): void {
		foreach ( $queries as $i => $query ) {
			$this->assertSame( self::rubix( $knn, $query ), Nunil_Knn_Predictor::predict_label( $knn, $query ), "$message, query $i ($query)" );
		}
	}

	/**
	 * Whether the fast prediction was used for a classifier (not predict()).
	 *
	 * @param KNearestNeighbors $knn The classifier.
	 * @return bool
	 */
	private static function prepared( KNearestNeighbors $knn ): bool {
		$property = new ReflectionProperty( Nunil_Knn_Predictor::class, 'prepared' );
		nunil_test_accessible( $property );
		$prepared = (array) $property->getValue();
		return isset( $prepared[ spl_object_id( $knn ) ] ) && false !== $prepared[ spl_object_id( $knn ) ];
	}

	public function test_models_of_the_fixtures(): void {
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
		\NUNIL\no_unsafe_inline_activate( false );
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		foreach ( array( 300, 2000 ) as $rows ) {
			Nunil_Bench_Fixtures::seed_db( $rows );
			Nunil_Bench_Runner::delete_models();
			foreach ( array( 'script', 'style', 'event' ) as $type ) {
				$knn = ( new Nunil_Knn_Trainer( $type ) )->get_trained( false );
				$this->assertInstanceOf( KNearestNeighbors::class, $knn );

				$samples = Closure::bind(
					function () {
						return $this->samples;
					},
					$knn,
					KNearestNeighbors::class
				)();
				$queries = array();
				for ( $i = 0; $i < 60; $i++ ) {
					$sample    = (string) $samples[ mt_rand( 0, count( $samples ) - 1 ) ][0];
					$queries[] = $sample;                                       // Distance 0, often with duplicates.
					$queries[] = self::flip( $sample, mt_rand( 1, 40 ) );       // Near a cluster.
					$queries[] = self::random_digest();                         // Far from everything.
				}
				$this->assert_same_labels( $knn, $queries, "$type, $rows rows" );
				$this->assertTrue( self::prepared( $knn ), "$type, $rows rows: fast prediction used" );
			}
		}
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
	}

	public function test_ties_on_distance_and_weight(): void {
		$center  = self::random_digest();
		$digests = array();
		$labels  = array();
		// Samples at distance 1 from the center, in round robin on three labels.
		$bytes = (string) hex2bin( $center );
		for ( $bit = 0; $bit < 24; $bit++ ) {
			$copy                 = $bytes;
			$copy[ $bit >> 3 ]    = chr( ord( $copy[ $bit >> 3 ] ) ^ ( 1 << ( $bit & 7 ) ) );
			$digests[]            = bin2hex( $copy );
			$labels[]             = 'cl' . ( $bit % 3 );
		}
		// The same digests again, with other labels: ties at every distance.
		foreach ( $digests as $i => $digest ) {
			$digests[] = $digest;
			$labels[]  = 'dup' . ( $i % 2 );
		}
		// Some far samples.
		for ( $i = 0; $i < 30; $i++ ) {
			$digests[] = self::random_digest();
			$labels[]  = 'far' . ( $i % 4 );
		}
		$queries = array( $center );
		for ( $i = 0; $i < 40; $i++ ) {
			$queries[] = self::flip( $center, mt_rand( 1, 6 ) );
		}
		$queries[] = $digests[0];
		$queries[] = $digests[30];
		foreach ( array( 1, 2, 3, 4, 5, 6, 7, 10 ) as $k ) {
			Nunil_Knn_Predictor::reset();
			$knn = self::knn( $digests, $labels, $k );
			$this->assert_same_labels( $knn, $queries, "k=$k" );
			$this->assertTrue( self::prepared( $knn ) );
		}
	}

	/**
	 * A small cluster near the query and a large one far from it, as in the whitelist by cluster
	 * of the block editor: without a maximum distance the far samples outweigh the near ones.
	 *
	 * @return array{0: KNearestNeighbors, 1: string}
	 */
	private static function small_near_and_large_far(): array {
		mt_srand( 7 );
		$near    = self::random_digest();
		$far     = self::random_digest();
		$digests = array();
		$labels  = array();
		for ( $i = 0; $i < 4; $i++ ) {
			$digests[] = self::flip( $near, 14 );
			$labels[]  = 'small';
		}
		for ( $i = 0; $i < 95; $i++ ) {
			$digests[] = self::flip( $far, 8 );
			$labels[]  = 'large';
		}
		return array( self::knn( $digests, $labels, 30 ), self::flip( $near, 12 ) );
	}

	public function test_only_the_samples_within_the_maximum_distance_vote(): void {
		list( $knn, $query ) = self::small_near_and_large_far();
		$this->assertSame( 'large', self::rubix( $knn, $query ), 'predict() of Rubix: the far samples win' );
		$this->assertSame( 'large', Nunil_Knn_Predictor::predict_label( $knn, $query ), 'Without a maximum distance, as predict()' );
		$this->assertSame( 'small', Nunil_Knn_Predictor::predict_label( $knn, $query, 60 ) );
	}

	public function test_no_sample_within_the_maximum_distance(): void {
		list( $knn ) = self::small_near_and_large_far();
		$this->assertSame( '', Nunil_Knn_Predictor::predict_label( $knn, self::random_digest(), 20 ) );
		$this->assertSame( '', Nunil_Knn_Predictor::predict_label( $knn, self::random_digest(), -1 ) );
	}

	public function test_fewer_samples_than_k(): void {
		$digests = array( self::random_digest(), self::random_digest(), self::random_digest() );
		$knn     = self::knn( $digests, array( 'a', 'b', 'a' ), 5 );
		$this->assert_same_labels( $knn, array( $digests[1], self::random_digest() ), 'k > samples' );
	}

	public function test_uppercase_digests(): void {
		$digests = array();
		$labels  = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$digest    = self::random_digest();
			$digests[] = 0 === $i % 2 ? strtoupper( $digest ) : $digest;
			$labels[]  = 'cl' . ( $i % 5 );
		}
		$knn = self::knn( $digests, $labels, 5 );
		$this->assert_same_labels( $knn, array( strtoupper( $digests[1] ), $digests[2], self::random_digest() ), 'uppercase' );
	}

	public function test_invalid_digests_use_predict(): void {
		$digests   = array();
		$labels    = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$digests[] = self::random_digest();
			$labels[]  = 'cl' . ( $i % 3 );
		}
		$knn = self::knn( $digests, $labels, 3 );
		// Query of the wrong length: compute() falls back on Nilsimsa::compareDigests().
		$query = substr( self::random_digest(), 0, 62 );
		$this->assertSame( self::rubix( $knn, $query ), Nunil_Knn_Predictor::predict_label( $knn, $query ) );

		// A sample that is not 64 hexadecimal digits: the whole model goes through predict().
		$digests[5] = substr( self::random_digest(), 0, 62 );
		Nunil_Knn_Predictor::reset();
		$knn = self::knn( $digests, $labels, 3 );
		$this->assert_same_labels( $knn, array( self::random_digest(), $digests[6] ), 'invalid sample' );
		$this->assertFalse( self::prepared( $knn ) );
	}

	public function test_other_objects_use_predict(): void {
		$wrapped = new class() {
			/**
			 * Calls.
			 *
			 * @var int
			 */
			public $calls = 0;

			/**
			 * Fake predict().
			 *
			 * @param Unlabeled $dataset The dataset.
			 * @return array<string>
			 */
			public function predict( Unlabeled $dataset ): array {
				++$this->calls;
				return array( 'label-' . count( $dataset->samples() ) );
			}
		};
		$this->assertSame( 'label-1', Nunil_Knn_Predictor::predict_label( $wrapped, self::random_digest() ) );
		$this->assertSame( 1, $wrapped->calls );
	}

	public function test_untrained_classifier_throws_as_predict(): void {
		$knn = new KNearestNeighbors( 3, true, new Nunil_Hamming_Distance() );
		$this->expectException( \Rubix\ML\Exceptions\RuntimeException::class );
		Nunil_Knn_Predictor::predict_label( $knn, self::random_digest() );
	}

	public function test_the_model_is_not_changed(): void {
		$digests = array();
		$labels  = array();
		for ( $i = 0; $i < 40; $i++ ) {
			$digests[] = self::random_digest();
			$labels[]  = 'cl' . ( $i % 4 );
		}
		$knn    = self::knn( $digests, $labels, 3 );
		$before = serialize( $knn );
		Nunil_Knn_Predictor::predict_label( $knn, self::random_digest() );
		Nunil_Knn_Predictor::predict_label( $knn, $digests[3] );
		$this->assertSame( $before, serialize( $knn ) );
	}
}
