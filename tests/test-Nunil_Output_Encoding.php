<?php declare(strict_types=1);
/**
 * Non-ASCII characters in the code written in the page (1.4.0).
 *
 * The DOMDocument built by masterminds/html5 was written by DOMDocument::saveHTML(): libxml
 * turned every non-ASCII character into a named entity, even inside script and style, where
 * browsers do not decode entities. The code sent was not the captured one: strings changed
 * and the hash of the whitelisted code no longer matched.
 */
final class Nunil_Output_EncodingTest extends \WP_UnitTestCase {

	const SCRIPT = 'console.log("città’ — ok");';

	const STYLE = 'p::after{content:"→ è"}';

	const JSON = '{"description":"That’s what they’ve done"}';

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

	private static function page(): string {
		return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Città</title>'
			. '<script>' . self::SCRIPT . '</script>'
			. '<style>' . self::STYLE . '</style>'
			. '<script type="application/ld+json">' . self::JSON . '</script>'
			. '</head><body><p title="a &amp; b">x &lt; y &amp; z</p></body></html>';
	}

	private static function manipulated( string $parser ): string {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		self::use_parser( $dom, $parser );
		$dom->load_html( self::page() );
		$dom->get_local_csp();
		return strval( $dom->get_manipulated() );
	}

	/**
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_script_and_style_keep_their_characters( string $parser ): void {
		$html = self::manipulated( $parser );

		$this->assertMatchesRegularExpression( '#<script[^>]*>' . preg_quote( self::SCRIPT, '#' ) . '</script>#u', $html );
		$this->assertMatchesRegularExpression( '#<style[^>]*>' . preg_quote( self::STYLE, '#' ) . '</style>#u', $html );
		$this->assertStringContainsString( self::JSON . '</script>', $html );
	}

	/**
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_markup_stays_escaped( string $parser ): void {
		$html = self::manipulated( $parser );

		$this->assertStringStartsWith( '<!DOCTYPE html>', $html );
		$this->assertStringContainsString( 'x &lt; y &amp; z', $html );
		$this->assertStringContainsString( 'a &amp; b', $html );
	}
}
