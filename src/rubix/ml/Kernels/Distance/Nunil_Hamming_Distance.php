<?php
/**
 * Clustering distance function
 *
 * This class provides Custom Distance Function used for DBSCAN Clustering
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound
namespace Rubix\ML\Kernels\Distance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rubix\ML\DataType;
use Beager\Nilsimsa;
use Rubix\ML\Kernels\Distance\Distance;

/**
 * Hamming Distance for Clustering
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Hamming_Distance implements Distance {
	/**
	 * Maximum number of digests kept in the cache of digests converted to words
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const WORDS_CACHE_SIZE = 20000;

	/**
	 * Digests converted to 8 words of 32 bits, or false if a digest is not 64 hex digits
	 *
	 * Static, so that it is shared by the kernels of all the estimators and it is not saved
	 * with the persistent models.
	 *
	 * @since 1.4.0
	 * @var array<string, list<int>|false>
	 */
	private static $words = array();

	/**
	 * Return the data types that this kernel is compatible with.
	 *
	 * @internal
	 *
	 * @return list<\Rubix\ML\DataType>
	 */
	public function compatibility(): array {
		return array(
			DataType::categorical(),
		);
	}

	/**
	 * Calculate distance between 2 Nilsimsa hex digests.
	 *
	 * @param array<int, string> $a Nilsimsa array digest.
	 * @param array<int, string> $b Nilsimsa array digest.
	 *
	 * @return float
	 */
	public function compute( array $a, array $b ): float {
		$x = self::to_words( $a[0] );
		$y = self::to_words( $b[0] );
		if ( false === $x || false === $y ) {
			$similarity = Nilsimsa::compareDigests( $a[0], $b[0], true, true );
			return floatval( 128 - $similarity );
		}

		/*
		 * Number of different bits between the two digests: XOR of every word and population
		 * count with bit arithmetic. Same result of Nilsimsa::compareDigests() (128 - similarity),
		 * without the 128 calls to substr() and hexdec() it makes for every couple of digests.
		 */
		$bits = 0;
		for ( $i = 0; $i < 8; $i++ ) {
			$v     = $x[ $i ] ^ $y[ $i ];
			$v     = $v - ( ( $v >> 1 ) & 0x55555555 );
			$v     = ( $v & 0x33333333 ) + ( ( $v >> 2 ) & 0x33333333 );
			$bits += ( ( ( ( $v + ( $v >> 4 ) ) & 0x0F0F0F0F ) * 0x01010101 ) & 0xFFFFFFFF ) >> 24;
		}

		return floatval( $bits );
	}

	/**
	 * Converts a Nilsimsa hex digest to 8 words of 32 bits
	 *
	 * @since 1.4.0
	 * @param string $digest The hex digest (64 hex digits).
	 * @return list<int>|false False if the digest is not 64 hex digits.
	 */
	private static function to_words( $digest ) {
		if ( ! isset( self::$words[ $digest ] ) ) {
			if ( count( self::$words ) >= self::WORDS_CACHE_SIZE ) {
				self::$words = array();
			}
			$words = false;
			if ( 64 === strlen( $digest ) && 64 === strspn( $digest, '0123456789abcdefABCDEF' ) ) {
				$unpacked = unpack( 'N8', (string) hex2bin( $digest ) );
				if ( is_array( $unpacked ) ) {
					$words = array_values( array_map( 'intval', $unpacked ) );
				}
			}
			self::$words[ $digest ] = $words;
		}
		return self::$words[ $digest ];
	}

	/**
	 * The words of a digest, as compared by compute()
	 *
	 * Eight unsigned 32-bit integers, or false if the digest is not 64 hexadecimal digits.
	 * Used by Nunil_Knn_Predictor, which counts the different bits in the same way.
	 *
	 * @since 1.4.0
	 * @param mixed $digest The digest.
	 * @return list<int>|false
	 */
	public static function digest_words( $digest ) {
		return is_string( $digest ) ? self::to_words( $digest ) : false;
	}

	/**
	 * Return the string representation of the object.
	 *
	 * @internal
	 *
	 * @return string
	 */
	public function __toString(): string {
		return 'Nilsimsa Hamming';
	}
}
