<?php declare(strict_types=1);
/**
 * Distance between Nilsimsa digests (Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance).
 *
 * The distance must be the same of Nilsimsa::compareDigests() (128 - similarity).
 */

use Beager\Nilsimsa;
use Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance;

final class Nunil_Hamming_DistanceTest extends \WP_UnitTestCase {

	private function expected( string $a, string $b ): float {
		return floatval( 128 - Nilsimsa::compareDigests( $a, $b, true, true ) );
	}

	public function test_same_distance_of_nilsimsa_on_random_and_near_digests(): void {
		mt_srand( 20261213 );
		$kernel  = new Nunil_Hamming_Distance();
		$digests = array();
		for ( $i = 0; $i < 300; $i++ ) {
			$digests[] = bin2hex( random_bytes( 32 ) );
		}
		for ( $i = 0; $i < 3000; $i++ ) {
			$a = $digests[ $i % 300 ];
			$b = $digests[ mt_rand( 0, 299 ) ];
			if ( 0 === $i % 2 ) {
				// Near digest: a few hex digits changed.
				$b = $a;
				for ( $j = mt_rand( 0, 4 ); $j > 0; $j-- ) {
					$b = substr_replace( $b, dechex( mt_rand( 0, 15 ) ), mt_rand( 0, 63 ), 1 );
				}
			}
			$this->assertSame( $this->expected( $a, $b ), $kernel->compute( array( $a ), array( $b ) ), "$a $b" );
		}
	}

	public function test_same_distance_on_digests_of_contents(): void {
		$kernel   = new Nunil_Hamming_Distance();
		$contents = array(
			'var a = 1;',
			'var a = 2;',
			"window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}",
			"window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());",
			'.hidden { display: none; }',
			'',
		);
		foreach ( $contents as $c1 ) {
			foreach ( $contents as $c2 ) {
				$a = ( new Nilsimsa( $c1 ) )->hexDigest();
				$b = ( new Nilsimsa( $c2 ) )->hexDigest();
				$this->assertSame( $this->expected( $a, $b ), $kernel->compute( array( $a ), array( $b ) ) );
			}
		}
	}

	public function test_extreme_values(): void {
		$kernel = new Nunil_Hamming_Distance();
		$zeros  = str_repeat( '0', 64 );
		$ones   = str_repeat( 'f', 64 );
		$this->assertSame( 0.0, $kernel->compute( array( $zeros ), array( $zeros ) ) );
		$this->assertSame( 256.0, $kernel->compute( array( $zeros ), array( $ones ) ) );
		$this->assertSame( $this->expected( $zeros, $ones ), $kernel->compute( array( $zeros ), array( $ones ) ) );
	}

	public function test_upper_case_digests(): void {
		$kernel = new Nunil_Hamming_Distance();
		$a      = bin2hex( random_bytes( 32 ) );
		$b      = bin2hex( random_bytes( 32 ) );
		$this->assertSame( $this->expected( strtoupper( $a ), $b ), $kernel->compute( array( strtoupper( $a ) ), array( $b ) ) );
	}

	/**
	 * Strings that are not 64 hex digits are passed to Nilsimsa::compareDigests(), as before.
	 *
	 * @dataProvider invalidProvider
	 */
	public function test_invalid_digests_fall_back_to_nilsimsa( string $invalid ): void {
		$kernel = new Nunil_Hamming_Distance();
		$valid  = bin2hex( random_bytes( 32 ) );
		// Nilsimsa::compareDigests() raises deprecation notices (hexdec) on these strings.
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertSame( @$this->expected( $invalid, $valid ), @$kernel->compute( array( $invalid ), array( $valid ) ) );
		$this->assertSame( @$this->expected( $valid, $invalid ), @$kernel->compute( array( $valid ), array( $invalid ) ) );
		// phpcs:enable
	}

	public function invalidProvider(): array {
		return array(
			'short'   => array( 'abcdef' ),
			'long'    => array( str_repeat( 'a', 66 ) ),
			'not hex' => array( str_repeat( 'g', 64 ) ),
			'spaces'  => array( ' ' . str_repeat( 'a', 63 ) ),
		);
	}
}
