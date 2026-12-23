<?php declare(strict_types=1);
/**
 * Lookups in the whitelist through in-memory indexes (Nunil_Manipulate_DOM).
 *
 * Since 1.4.0 check_single_whitelist() and check_res_wl() look rows up by hash and by URL
 * instead of scanning all the rows: the result has to be the one of the scan, including the
 * rules on the first matching row (blacklisted rows, 'v-capt' rows, rows of other tags).
 */
final class Nunil_Manipulate_DOM_IndexTest extends \WP_UnitTestCase {

	/**
	 * The object under test.
	 *
	 * @var \NUNIL\Nunil_Manipulate_DOM
	 */
	private $dom;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$this->dom = new \NUNIL\Nunil_Manipulate_DOM();
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Sets a private property.
	 *
	 * @param string $name  Property name.
	 * @param mixed  $value Value.
	 * @return void
	 */
	private function set( string $name, $value ): void {
		$property = new ReflectionProperty( $this->dom, $name );
		nunil_test_accessible( $property );
		$property->setValue( $this->dom, $value );
	}

	/**
	 * Calls a private method.
	 *
	 * @param string       $name Method name.
	 * @param array<mixed> $args Arguments.
	 * @return mixed
	 */
	private function call( string $name, array $args ) {
		$method = new ReflectionMethod( $this->dom, $name );
		nunil_test_accessible( $method );
		return $method->invokeArgs( $this->dom, $args );
	}

	/**
	 * A row of inline_rows or events_rows.
	 *
	 * @param string      $hash      The sha256 hash.
	 * @param string      $tagname   The tag name.
	 * @param string      $whitelist '1' or '0'.
	 * @param string|null $event     The event attribute.
	 * @return \stdClass
	 */
	private static function row( string $hash, string $tagname, string $whitelist, ?string $event = null ): \stdClass {
		return (object) array(
			'sha256'          => $hash,
			'sha384'          => 'x' . $hash,
			'sha512'          => 'y' . $hash,
			'tagname'         => $tagname,
			'whitelist'       => $whitelist,
			'event_attribute' => $event,
			'clustername'     => 'Unclustered',
		);
	}

	/**
	 * The scan used before 1.4.0, as reference.
	 *
	 * @param array<int|string, \stdClass> $list    The rows.
	 * @param array<string, string>        $hashes  The hashes.
	 * @param string                       $tagname The tag name.
	 * @param string|null                  $event   The event attribute.
	 * @return int|string|false
	 */
	private static function scan( array $list, array $hashes, string $tagname, ?string $event ) {
		$in_use = $hashes['in_use'];
		$fhash  = $hashes[ $in_use ];
		foreach ( $list as $index => $obj ) {
			if ( $fhash === $obj->$in_use && ( 'v-capt' === $obj->tagname || $tagname === $obj->tagname ) && ( null === $event || $event === $obj->event_attribute ) ) {
				return '1' === $obj->whitelist ? $index : false;
			}
		}
		return false;
	}

	/**
	 * Hashes for a lookup.
	 *
	 * @param string $hash   The hash.
	 * @param string $in_use The algorithm in use.
	 * @return array<string, string>
	 */
	private static function hashes( string $hash, string $in_use = 'sha256' ): array {
		return array(
			'sha256' => $hash,
			'sha384' => 'x' . $hash,
			'sha512' => 'y' . $hash,
			'in_use' => $in_use,
		);
	}

	public function test_inline_lookup_matches_the_scan(): void {
		$rows = array(
			self::row( 'AAA=', 'style', '1' ),   // Same hash, other tag: skipped for scripts.
			self::row( 'AAA=', 'script', '0' ),  // First match for scripts: blacklisted.
			self::row( 'AAA=', 'script', '1' ),
			self::row( 'BBB=', 'v-capt', '1' ),  // Captured by a violation report: any tag.
			self::row( 'CCC=', 'script', '1' ),
			self::row( '123', 'script', '1' ),   // Numeric string, becomes an integer array key.
			self::row( 'ddd=', 'script', '1' ),  // Case matters.
		);
		$this->set( 'inline_rows', $rows );

		$cases = array();
		foreach ( array( 'AAA=', 'BBB=', 'CCC=', '123', 'ddd=', 'DDD=', 'none' ) as $hash ) {
			foreach ( array( 'script', 'style', 'div' ) as $tagname ) {
				foreach ( array( 'sha256', 'sha384', 'sha512' ) as $in_use ) {
					$cases[] = array( self::hashes( $hash, $in_use ), $tagname );
				}
			}
		}
		foreach ( $cases as $case ) {
			$this->assertSame(
				self::scan( $rows, $case[0], $case[1], null ),
				$this->call( 'check_single_whitelist', array( $case[0], $case[1] ) ),
				$case[0][ $case[0]['in_use'] ] . ' ' . $case[0]['in_use'] . ' ' . $case[1]
			);
		}
		$this->assertFalse( $this->call( 'check_single_whitelist', array( self::hashes( 'AAA=' ), 'script' ) ), 'The first matching row is blacklisted' );
		$this->assertSame( 0, $this->call( 'check_single_whitelist', array( self::hashes( 'AAA=' ), 'style' ) ) );
		$this->assertSame( 3, $this->call( 'check_single_whitelist', array( self::hashes( 'BBB=' ), 'div' ) ) );
	}

	public function test_event_lookup_matches_the_scan(): void {
		$rows = array(
			self::row( 'EEE=', 'button', '1', 'onclick' ),
			self::row( 'EEE=', 'button', '0', 'onmouseover' ),
			self::row( 'EEE=', 'a', '1', 'onmouseover' ),
			self::row( 'FFF=', 'v-capt', '1', 'onload' ),
		);
		$this->set( 'events_rows', $rows );

		foreach ( array( 'EEE=', 'FFF=', 'none' ) as $hash ) {
			foreach ( array( 'button', 'a', 'body' ) as $tagname ) {
				foreach ( array( 'onclick', 'onmouseover', 'onload' ) as $event ) {
					$this->assertSame(
						self::scan( $rows, self::hashes( $hash ), $tagname, $event ),
						$this->call( 'check_single_whitelist', array( self::hashes( $hash ), $tagname, $event ) ),
						"$hash $tagname $event"
					);
				}
			}
		}
	}

	public function test_external_lookup_uses_the_first_row_of_a_url_for_the_directive(): void {
		$rows = array(
			(object) array(
				'directive'  => 'script-src',
				'src_attrib' => 'https://example.org/a.js',
				'whitelist'  => '0',
			),
			(object) array(
				'directive'  => 'script-src',
				'src_attrib' => 'https://example.org/a.js',
				'whitelist'  => '1',
			),
			(object) array(
				'directive'  => 'script-src',
				'src_attrib' => 'https://example.org/b.js',
				'whitelist'  => '1',
			),
			(object) array(
				'directive'  => 'img-src',
				'src_attrib' => 'https://example.org/c.js',
				'whitelist'  => '1',
			),
		);
		$this->set( 'external_rows', $rows );

		$this->assertFalse( $this->call( 'check_res_wl', array( 'https://example.org/a.js', 'script-src' ) ), 'The first row of the URL is blacklisted' );
		$this->assertSame( 2, $this->call( 'check_res_wl', array( 'https://example.org/b.js', 'script-src' ) ) );
		$this->assertFalse( $this->call( 'check_res_wl', array( 'https://example.org/B.js', 'script-src' ) ) );
		$this->assertFalse( $this->call( 'check_res_wl', array( 'https://example.org/c.js', 'script-src' ) ), 'Whitelisted for another directive' );
		$this->assertSame( 3, $this->call( 'check_res_wl', array( 'https://example.org/c.js', 'img-src' ) ) );
		$this->assertFalse( $this->call( 'check_res_wl', array( 'https://example.org/b.js', 'style-src' ) ) );
	}
}
