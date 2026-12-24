<?php
/**
 * Tests of Nunil_RBX: the RBX format of Rubix ML without ReflectionProperty::setAccessible()
 *
 * @package No_unsafe-inline
 */

use Rubix\ML\Classifiers\KNearestNeighbors;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Datasets\Unlabeled;
use Rubix\ML\Encoding;
use Rubix\ML\Exceptions\ClassRevisionMismatch;
use Rubix\ML\Exceptions\RuntimeException;
use Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance;
use Rubix\ML\Serializers\Nunil_RBX;
use Rubix\ML\Serializers\RBX;

/**
 * Nunil_RBX writes and reads the same files of RBX.
 */
class Nunil_RBXTest extends WP_UnitTestCase {

	/**
	 * A trained classifier like the ones of the plugin.
	 *
	 * @return KNearestNeighbors
	 */
	private function model(): KNearestNeighbors {
		$samples = array();
		$labels  = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$samples[] = array( hash( 'sha256', 'sample ' . $i ) );
			$labels[]  = 0 === $i % 2 ? 'Cl_a' : 'Cl_b';
		}
		$model = new KNearestNeighbors( 3, true, new Nunil_Hamming_Distance() );
		$model->train( new Labeled( $samples, $labels ) );
		return $model;
	}

	public function test_the_revision_is_the_one_of_rubix(): void {
		$model = $this->model();
		$this->assertSame( $model->revision(), Nunil_RBX::revision( $model ) );
		$untrained = new KNearestNeighbors( 5, false, new Nunil_Hamming_Distance() );
		$this->assertSame( $untrained->revision(), Nunil_RBX::revision( $untrained ) );
	}

	public function test_the_file_is_the_one_of_rbx(): void {
		$model = $this->model();
		$this->assertSame( (string) ( new RBX() )->serialize( $model ), (string) ( new Nunil_RBX() )->serialize( $model ) );
	}

	public function test_a_file_saved_by_rbx_is_read(): void {
		$model  = $this->model();
		$loaded = ( new Nunil_RBX() )->deserialize( ( new RBX() )->serialize( $model ) );
		$this->assertInstanceOf( KNearestNeighbors::class, $loaded );
		$probe = new Unlabeled( array( array( hash( 'sha256', 'sample 3' ) ), array( hash( 'sha256', 'other' ) ) ) );
		$this->assertSame( $model->predict( $probe ), $loaded->predict( $probe ) );

		// And RBX reads the files of Nunil_RBX.
		$this->assertInstanceOf( KNearestNeighbors::class, ( new RBX() )->deserialize( ( new Nunil_RBX() )->serialize( $model ) ) );
	}

	public function test_a_different_revision_is_rejected(): void {
		$magic = "\241RBX\r\n\032\n";
		$data  = substr( (string) ( new Nunil_RBX() )->serialize( $this->model() ), strlen( $magic ) );
		list( $version, $checksum, $header, $payload ) = explode( "\n", $data, 4 );
		unset( $checksum );
		$header = (string) wp_json_encode( array_replace_recursive( (array) json_decode( $header, true ), array( 'class' => array( 'revision' => '00000000' ) ) ) );
		$forged = $magic . $version . "\n" . 'crc32b:' . hash( 'crc32b', $header ) . "\n" . $header . "\n" . $payload;

		$this->expectException( ClassRevisionMismatch::class );
		( new Nunil_RBX() )->deserialize( new Encoding( $forged ) );
	}

	/**
	 * Data that are not a valid RBX file.
	 *
	 * @return array<string, array{string}>
	 */
	public function invalid_data(): array {
		return array(
			'not RBX'          => array( 'hello' ),
			'truncated header' => array( "\241RBX\r\n\032\n1\ncrc32b:00000000" ),
			'bad checksum'     => array( "\241RBX\r\n\032\n1\ncrc32b:00000000\n{}\nx" ),
			'unknown hash'     => array( "\241RBX\r\n\032\n1\nnohash:00\n{}\nx" ),
		);
	}

	/**
	 * Invalid data: an exception of Rubix, not a PHP error.
	 *
	 * @dataProvider invalid_data
	 * @param string $data The data.
	 * @return void
	 */
	public function test_invalid_data_is_rejected( string $data ): void {
		$this->expectException( RuntimeException::class );
		( new Nunil_RBX() )->deserialize( new Encoding( $data ) );
	}

	public function test_corrupted_data_is_rejected(): void {
		$data = (string) ( new Nunil_RBX() )->serialize( $this->model() );
		$this->expectException( RuntimeException::class );
		( new Nunil_RBX() )->deserialize( new Encoding( substr( $data, 0, -1 ) . chr( ord( substr( $data, -1 ) ) ^ 1 ) ) );
	}
}
