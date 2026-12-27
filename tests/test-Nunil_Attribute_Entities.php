<?php declare(strict_types=1);
/**
 * Character references in the event handler, style and srcdoc attributes (1.4.0).
 *
 * HTML5DOMDocument (libxml 2.13.9 or earlier, PHP < 8.4) decoded them with the default flags
 * of html_entity_decode(): until PHP 8.0 &#039; (written by esc_attr() for ') stayed in the
 * value, and &apos; stays with every PHP version. The handlers were captured, hashed and
 * moved with the reference in their code (a syntax error in the injected script).
 */
final class Nunil_Attribute_EntitiesTest extends \WP_UnitTestCase {

	const ONCLICK = "return confirm('Sure?')";

	const STYLE = "font-family: 'Open Sans'";

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The parsers that Nunil_Capture::detect_method() can choose with this PHP version.
	 *
	 * @return array<string, array{string}>
	 */
	public function parsers(): array {
		if ( version_compare( PHP_VERSION, '8.4.0' ) >= 0 ) {
			return array( 'PHP_DOM_HTMLDOC' => array( 'PHP_DOM_HTMLDOC' ) );
		}
		return array(
			'MASTERMINDS' => array( 'MASTERMINDS' ),
			'IVOPETKOV'   => array( 'IVOPETKOV' ),
		);
	}

	/**
	 * The references written for the quotes.
	 *
	 * @return array<string, array{string}>
	 */
	public function references(): array {
		return array(
			'&#039;' => array( '&#039;' ),
			'&apos;' => array( '&apos;' ),
			'&#39;'  => array( '&#39;' ),
		);
	}

	/**
	 * Parsers × references.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function cases(): array {
		$cases = array();
		foreach ( $this->parsers() as $parser => $p ) {
			foreach ( $this->references() as $reference => $r ) {
				$cases[ $parser . ' ' . $reference ] = array( $p[0], $r[0] );
			}
		}
		return $cases;
	}

	private static function use_parser( \NUNIL\Nunil_Capture $capture, string $parser ): void {
		$property = new ReflectionProperty( \NUNIL\Nunil_Capture::class, 'dommethod' );
		nunil_test_accessible( $property );
		$property->setValue( $capture, $parser );
		if ( 'IVOPETKOV' === $parser ) {
			$document                     = new \IvoPetkov\HTML5DOMDocument();
			$document->preserveWhiteSpace = true;
			$capture->domdocument         = $document;
		} elseif ( 'MASTERMINDS' === $parser ) {
			$html5 = new ReflectionProperty( \NUNIL\Nunil_Capture::class, 'html5' );
			nunil_test_accessible( $html5 );
			$html5->setValue(
				$capture,
				new \Masterminds\HTML5(
					array(
						'encode_entities' => false,
						'disable_html_ns' => true,
					)
				)
			);
		}
	}

	private static function page( string $reference ): string {
		$onclick = str_replace( "'", $reference, self::ONCLICK );
		$style   = str_replace( "'", $reference, self::STYLE );
		return '<!DOCTYPE html><html><head><title>t</title></head><body>'
			. '<button onclick="' . $onclick . '" style="' . $style . '">b</button>'
			. '</body></html>';
	}

	/**
	 * @dataProvider cases
	 * @param string $parser    The parser.
	 * @param string $reference The reference for the quote.
	 * @return void
	 */
	public function test_values_are_decoded( string $parser, string $reference ): void {
		$capture = new \NUNIL\Nunil_Capture();
		self::use_parser( $capture, $parser );
		$capture->load_html( self::page( $reference ) );

		$handlers = $capture->get_event_handlers_in_page();
		$this->assertSame( self::ONCLICK, $handlers[0]['script'] ?? null );
		$styles = $capture->get_inline_style_in_page();
		$this->assertSame( self::STYLE, $styles[0]['script'] ?? null );
	}

	/**
	 * @dataProvider cases
	 * @param string $parser    The parser.
	 * @param string $reference The reference for the quote.
	 * @return void
	 */
	public function test_moved_code_is_decoded( string $parser, string $reference ): void {
		global $wpdb;
		$capture = new \NUNIL\Nunil_Capture();
		self::use_parser( $capture, $parser );
		$capture->load_html( self::page( $reference ) );
		$capture->capture_handlers();
		$capture->capture_inline_style();
		foreach ( array( 'inline_scripts', 'event_handlers' ) as $table ) {
			$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'nunil_' . $table . ' SET whitelist = 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		wp_cache_flush();

		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		self::use_parser( $dom, $parser );
		$dom->load_html( self::page( $reference ) );
		$dom->get_local_csp();
		$html = strval( $dom->get_manipulated() );

		$this->assertStringNotContainsString( 'onclick=', $html, 'Moved' );
		$this->assertStringContainsString( "return function (event) {\n" . self::ONCLICK . "\n}", $html, 'Decoded code in the injected script' );
		$this->assertStringContainsString( wp_json_encode( self::STYLE . ';', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES ), $html, 'Decoded style in the injected script' );
	}
}
