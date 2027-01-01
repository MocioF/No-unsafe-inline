<?php
/**
 * Fast prediction for the k-nearest neighbors classifiers of the plugin
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.4.0
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound
namespace Rubix\ML\Classifiers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rubix\ML\Datasets\Unlabeled;
use Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance;

/**
 * Predicts the label of a Nilsimsa digest with an exact prefilter
 *
 * KNearestNeighbors::predict() computes the distance of the digest from every sample of the
 * model through the kernel, one method call per sample, and keeps the nearest ones in a heap.
 * Here the distances are computed in a single loop on the words of the digests (the same bit
 * count of Nunil_Hamming_Distance::compute()); then the classifier itself decides, with its own
 * predictSample(), on the samples whose distance is not greater than the k-th smallest one,
 * in their original order.
 *
 * The label is the one predict() returns on the whole model: every excluded sample is farther
 * than at least k included ones, so it can not be among the k nearest; the included ones are
 * the same samples, in the same relative order, so ties are resolved in the same way.
 * Weights and argmax stay those of Rubix.
 *
 * When the classifier, its kernel or a digest are not the expected ones (other estimators,
 * other kernels, digests that are not 64 hexadecimal digits, a version of Rubix with other
 * properties), predict() is used.
 *
 * @since 1.4.0
 */
final class Nunil_Knn_Predictor {

	/**
	 * Maximum number of classifiers prepared at the same time
	 *
	 * A request uses at most three classifiers (scripts, styles, event handlers).
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const MAX_PREPARED = 8;

	/**
	 * Classifiers prepared for the fast prediction, by object id
	 *
	 * @since 1.4.0
	 * @var array<int, array{classifier: KNearestNeighbors, decider: KNearestNeighbors, k: int, keys: list<int>, words: list<list<int>>, samples: list<list<float|int|string>>, labels: array<string>}|false>
	 */
	private static $prepared = array();

	/**
	 * Closure that reads the model of a classifier (see read_model())
	 *
	 * @since 1.4.0
	 * @var \Closure|null
	 */
	private static $reader = null;

	/**
	 * Predicts the label of a digest
	 *
	 * With $max_distance only the samples within that distance vote (at most the k nearest of
	 * them), and the label is an empty string if there are none. Used for the whitelist by
	 * cluster, whose radius check accepts a label only if a sample of that cluster is within
	 * the radius: among the k nearest neighbours the far samples of a large cluster outweighed
	 * the few near samples of a small one (4 variants of a script at distance 25 lost against
	 * 26 samples at distance 120), and the content was rejected although near a whitelisted
	 * cluster. Without $max_distance the label is the one of predict() on the whole model.
	 *
	 * @since 1.4.0
	 * @param object     $classifier   The classifier (KNearestNeighbors).
	 * @param string     $digest       The Nilsimsa digest.
	 * @param float|null $max_distance Maximum distance of the samples that vote, or null.
	 * @return string The predicted label.
	 */
	public static function predict_label( $classifier, $digest, $max_distance = null ) {
		$prepared = $classifier instanceof KNearestNeighbors ? self::prepare( $classifier ) : false;
		$query    = Nunil_Hamming_Distance::digest_words( $digest );
		if ( false === $prepared || false === $query ) {
			return self::predict_with_rubix( $classifier, $digest );
		}

		/*
		 * Distances from all the samples, and how many samples are at each distance. The bit
		 * count is the one of Nunil_Hamming_Distance::compute(), written inline: a call per
		 * sample would cost more than the count itself.
		 */
		$distances = array();
		$histogram = array_fill( 0, 257, 0 );
		foreach ( $prepared['words'] as $i => $w ) {
			$bits = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$v     = $query[ $j ] ^ $w[ $j ];
				$v     = $v - ( ( $v >> 1 ) & 0x55555555 );
				$v     = ( $v & 0x33333333 ) + ( ( $v >> 2 ) & 0x33333333 );
				$bits += ( ( ( ( $v + ( $v >> 4 ) ) & 0x0F0F0F0F ) * 0x01010101 ) & 0xFFFFFFFF ) >> 24;
			}
			$distances[ $i ] = $bits;
			++$histogram[ $bits ];
		}

		// The k-th smallest distance (distances go from 0 to 256 bits).
		$limit = 256;
		$count = 0;
		foreach ( $histogram as $bits => $samples_at ) {
			$count += $samples_at;
			if ( $count >= $prepared['k'] ) {
				$limit = $bits;
				break;
			}
		}

		if ( null !== $max_distance ) {
			if ( $max_distance < 0 ) {
				return '';
			}
			$limit = min( $limit, (int) floor( $max_distance ) );
		}

		// Samples within the k-th smallest distance (ties included), in their original order.
		$samples = array();
		$labels  = array();
		foreach ( $distances as $i => $bits ) {
			if ( $bits <= $limit ) {
				$key       = $prepared['keys'][ $i ];
				$samples[] = $prepared['samples'][ $key ];
				$labels[]  = $prepared['labels'][ $key ];
			}
		}

		if ( empty( $samples ) ) {
			return '';
		}

		$decider = $prepared['decider'];
		self::set_samples( $decider, $samples, $labels );
		return $decider->predictSample( array( $digest ) );
	}

	/**
	 * Prediction of Rubix on the whole model
	 *
	 * @since 1.4.0
	 * @param object $classifier The classifier.
	 * @param string $digest     The Nilsimsa digest.
	 * @return string
	 */
	private static function predict_with_rubix( $classifier, $digest ) {
		$labels = array();
		if ( is_callable( array( $classifier, 'predict' ) ) ) {
			$labels = (array) call_user_func( array( $classifier, 'predict' ), new Unlabeled( array( $digest ) ) );
		}
		return isset( $labels[0] ) && is_string( $labels[0] ) ? $labels[0] : '';
	}

	/**
	 * Forgets the data prepared for a classifier
	 *
	 * To be called after samples are added to the classifier (partial()): the prepared data
	 * are a copy of its samples.
	 *
	 * @since 1.4.0
	 * @param KNearestNeighbors $classifier The classifier.
	 * @return void
	 */
	public static function forget( KNearestNeighbors $classifier ): void {
		unset( self::$prepared[ spl_object_id( $classifier ) ] );
	}

	/**
	 * Reads the model of a classifier and prepares the words of its samples
	 *
	 * @since 1.4.0
	 * @param KNearestNeighbors $classifier The classifier.
	 * @return array{classifier: KNearestNeighbors, decider: KNearestNeighbors, k: int, keys: list<int>, words: list<list<int>>, samples: list<list<float|int|string>>, labels: array<string>}|false
	 *         False if the fast prediction can not be used.
	 */
	private static function prepare( KNearestNeighbors $classifier ) {
		$id = spl_object_id( $classifier );
		if ( isset( self::$prepared[ $id ] ) && ( false === self::$prepared[ $id ] || self::$prepared[ $id ]['classifier'] === $classifier ) ) {
			return self::$prepared[ $id ];
		}
		if ( count( self::$prepared ) >= self::MAX_PREPARED ) {
			self::$prepared = array();
		}

		$model = self::read_model( $classifier );
		$ready = false;
		if ( $model['kernel'] instanceof Nunil_Hamming_Distance && $model['k'] > 0 && count( $model['samples'] ) > 0 ) {
			$keys  = array();
			$words = array();
			$ready = true;
			foreach ( $model['samples'] as $key => $sample ) {
				$sample_words = ( 1 === count( $sample ) && is_string( current( $sample ) ) ) ? Nunil_Hamming_Distance::digest_words( current( $sample ) ) : false;
				if ( false === $sample_words || ! isset( $model['labels'][ $key ] ) ) {
					$ready = false;
					break;
				}
				$keys[]  = $key;
				$words[] = $sample_words;
			}
			if ( $ready ) {
				$ready = array(
					'classifier' => $classifier,
					'decider'    => clone $classifier,
					'k'          => $model['k'],
					'keys'       => $keys,
					'words'      => $words,
					'samples'    => $model['samples'],
					'labels'     => $model['labels'],
				);
			}
		}
		self::$prepared[ $id ] = $ready;
		return $ready;
	}

	/**
	 * Reads k, kernel, samples and labels of a classifier
	 *
	 * They are protected properties of KNearestNeighbors: they are read by a closure bound to
	 * the class, so that the models already saved (.rbx) keep working. Rubix ML is bundled with
	 * the plugin (vendor), so the properties are those of the bundled version; the test
	 * test-Nunil_Knn_Predictor.php compares the labels with predict() after every update.
	 *
	 * @since 1.4.0
	 * @param KNearestNeighbors $classifier The classifier.
	 * @return array{k: int, kernel: \Rubix\ML\Kernels\Distance\Distance, samples: list<list<float|int|string>>, labels: array<string>}
	 */
	private static function read_model( KNearestNeighbors $classifier ) {
		if ( null === self::$reader ) {
			self::$reader = \Closure::bind(
				function ( KNearestNeighbors $knn ) {
					return array(
						'k'       => $knn->k,
						'kernel'  => $knn->kernel,
						'samples' => $knn->samples,
						'labels'  => $knn->labels,
					);
				},
				null,
				KNearestNeighbors::class
			);
		}
		$reader = self::$reader;
		return $reader( $classifier );
	}

	/**
	 * Replaces samples and labels of the copy of the classifier used to decide
	 *
	 * @since 1.4.0
	 * @param KNearestNeighbors            $decider The copy of the classifier.
	 * @param list<list<float|int|string>> $samples The samples.
	 * @param array<int, string>           $labels  The labels.
	 * @return void
	 */
	private static function set_samples( KNearestNeighbors $decider, array $samples, array $labels ): void {
		$writer = \Closure::bind(
			function () use ( $samples, $labels ): void {
				$this->samples = $samples;
				$this->labels  = $labels;
			},
			$decider,
			KNearestNeighbors::class
		);
		if ( $writer instanceof \Closure ) {
			$writer();
		}
	}

	/**
	 * Forgets the prepared classifiers
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function reset(): void {
		self::$prepared = array();
	}
}
