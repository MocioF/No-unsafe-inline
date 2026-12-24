<?php
/**
 * RBX serializer without the deprecated ReflectionProperty::setAccessible()
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.4.0
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound
namespace Rubix\ML\Serializers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rubix\ML\Encoding;
use Rubix\ML\Persistable;
use Rubix\ML\Helpers\JSON;
use Rubix\ML\Exceptions\ClassRevisionMismatch;
use Rubix\ML\Exceptions\RuntimeException;

use const Rubix\ML\VERSION as LIBRARY_VERSION;

/**
 * The RBX format of Rubix ML, with the class revision computed by the plugin
 *
 * RBX::serialize() and RBX::deserialize() call Persistable::revision() (trait
 * AutotrackRevisions), which calls ReflectionProperty::setAccessible() on every property of the
 * model: since PHP 8.5 every call raises a deprecation. The models are saved and loaded in the
 * requests of the site, so with the errors on screen the deprecations ended in the pages and in
 * the answers of the AJAX actions (the JSON of "Test classifier" was no longer valid).
 *
 * This class writes and reads the same format, byte by byte: the revision is computed with the
 * same algorithm of AutotrackRevisions::revision(), calling setAccessible() only before PHP 8.1
 * (since 8.1 it has no effect). The .rbx files already saved stay valid, and vendor/ is not
 * changed.
 *
 * @since 1.4.0
 */
class Nunil_RBX extends RBX {

	/**
	 * Serialize a persistable object and return the data
	 *
	 * Same code of RBX::serialize(), with self::revision().
	 *
	 * @param Persistable $persistable The object.
	 * @return Encoding
	 */
	public function serialize( Persistable $persistable ): Encoding {
		$encoding = $this->base->serialize( $persistable );

		$hash = hash( self::CHECKSUM_HASH_TYPE, (string) $encoding );

		$header = JSON::encode(
			array(
				'library' => array(
					'version' => LIBRARY_VERSION,
				),
				'class'   => array(
					'name'     => get_class( $persistable ),
					'revision' => self::revision( $persistable ),
				),
				'data'    => array(
					'checksum' => array(
						'type' => self::CHECKSUM_HASH_TYPE,
						'hash' => $hash,
					),
					'length'   => $encoding->bytes(),
				),
			)
		);

		$hash = hash( self::CHECKSUM_HASH_TYPE, $header );

		$checksum = self::CHECKSUM_HASH_TYPE . ':' . $hash;

		$data  = self::IDENTIFIER_STRING;
		$data .= self::VERSION . self::EOL;
		$data .= $checksum . self::EOL;
		$data .= $header . self::EOL;
		$data .= $encoding;

		return new Encoding( $data );
	}

	/**
	 * Deserialize a persistable object and return it
	 *
	 * Same code of RBX::deserialize(), with self::revision().
	 *
	 * @param Encoding $encoding The data.
	 * @throws RuntimeException When the data is not valid.
	 * @throws ClassRevisionMismatch When the class has changed.
	 * @return Persistable
	 */
	public function deserialize( Encoding $encoding ): Persistable {
		if ( strpos( (string) $encoding, self::IDENTIFIER_STRING ) !== 0 ) {
			throw new RuntimeException( 'Unrecognized message format.' );
		}

		$data = substr( (string) $encoding, strlen( self::IDENTIFIER_STRING ) );

		list( $version, $checksum, $header, $payload ) = array_pad( explode( self::EOL, $data, 4 ), 4, null );

		if ( ! $version || ! $checksum || ! $header || ! $payload ) {
			throw new RuntimeException( 'Invalid message format.' );
		}

		if ( self::VERSION != $version ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- as in RBX: the version is read as a string.
			throw new RuntimeException( 'Incompatible with RBX version ' . esc_html( $version ) . '.' );
		}

		list( $type, $hash ) = array_pad( explode( ':', $checksum, 2 ), 2, null );

		if ( null === $type || null === $hash || ! in_array( $type, hash_algos(), true ) || hash( $type, $header ) !== $hash ) {
			throw new RuntimeException( 'Header checksum verification failed.' );
		}

		$header = JSON::decode( $header );

		$data_info  = isset( $header['data'] ) && is_array( $header['data'] ) ? $header['data'] : array();
		$checksums  = isset( $data_info['checksum'] ) && is_array( $data_info['checksum'] ) ? $data_info['checksum'] : array();
		$class_info = isset( $header['class'] ) && is_array( $header['class'] ) ? $header['class'] : array();
		$library    = isset( $header['library'] ) && is_array( $header['library'] ) ? $header['library'] : array();
		$length     = $data_info['length'] ?? null;
		$data_type  = $checksums['type'] ?? null;
		$data_hash  = $checksums['hash'] ?? null;
		$name       = $class_info['name'] ?? null;
		$revision   = $class_info['revision'] ?? null;

		if ( ! is_int( $length ) || ! is_string( $data_type ) || ! is_string( $data_hash ) || ! is_string( $name ) || ! is_string( $revision ) || ! in_array( $data_type, hash_algos(), true ) ) {
			throw new RuntimeException( 'Invalid message format.' );
		}

		if ( strlen( $payload ) !== $length ) {
			throw new RuntimeException( 'Data is corrupted.' );
		}

		if ( hash( $data_type, $payload ) !== $data_hash ) {
			throw new RuntimeException( 'Data checksum verification failed.' );
		}

		$persistable = $this->base->deserialize( new Encoding( $payload ) );

		if ( get_class( $persistable ) !== $name ) {
			throw new RuntimeException( 'Class name mismatch.' );
		}

		if ( self::revision( $persistable ) !== $revision ) {
			throw new ClassRevisionMismatch( isset( $library['version'] ) && is_string( $library['version'] ) ? $library['version'] : '' );
		}

		return $persistable;
	}

	/**
	 * The class revision hash of a persistable object
	 *
	 * Same algorithm of Rubix\ML\Traits\AutotrackRevisions::revision(): the object-property
	 * definition tree traversed in depth-first order, "type:name" of every initialized property,
	 * sorted, CRC32b. ReflectionProperty::setAccessible() is needed only before PHP 8.1 and is
	 * deprecated since PHP 8.5.
	 *
	 * @param object $persistable The object.
	 * @return string
	 */
	public static function revision( $persistable ): string {
		$stack  = array( $persistable );
		$tokens = array();

		while ( $stack ) {
			$current = array_pop( $stack );

			$reflector = new \ReflectionClass( $current );

			foreach ( $reflector->getProperties() as $property ) {
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}

				if ( $property->isInitialized( $current ) ) {
					$value = $property->getValue( $current );

					if ( is_object( $value ) ) {
						$stack[] = $value;
					}

					$type = $property->getType();

					if ( $type instanceof \ReflectionNamedType ) {
						$type = $type->getName();
					} else {
						$type = 'mixed';
					}

					$tokens[] = $type . ':' . $property->getName();
				}
			}
		}

		sort( $tokens );

		return hash( 'crc32b', implode( $tokens ) );
	}
}
