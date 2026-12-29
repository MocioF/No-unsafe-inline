<?php declare(strict_types=1);
/**
 * The HTML parser in the support box.
 */
final class Nunil_Html_Parser_InfoTest extends \WP_UnitTestCase {

	/**
	 * The parser chosen for the version of PHP.
	 *
	 * @return string
	 */
	private function expected_method(): string {
		if ( PHP_VERSION_ID >= 80400 ) {
			return 'PHP_DOM_HTMLDOC';
		}
		return 'MASTERMINDS';
	}

	public function test_detect_method_follows_php(): void {
		$this->assertSame( $this->expected_method(), \NUNIL\Nunil_Capture::detect_method() );
	}

	/**
	 * Since 1.4.0 the libraries in the plugin do not include ivopetkov/html5-dom-document-php.
	 */
	public function test_html5domdocument_is_not_shipped(): void {
		$this->assertFalse( class_exists( '\IvoPetkov\HTML5DOMDocument' ) );
		$version = new ReflectionMethod( \NUNIL\Nunil_Admin_Support_Box::class, 'library_version' );
		nunil_test_accessible( $version );
		$this->assertSame( '', $version->invoke( null, 'ivopetkov/html5-dom-document-php' ) );
	}

	/**
	 * Parsers and the start of what is shown.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function parsers_provider(): array {
		return array(
			'Dom\HTMLDocument' => array( 'PHP_DOM_HTMLDOC', 'Dom\HTMLDocument (PHP ', 'PHP 8.4' ),
			'Masterminds'      => array( 'MASTERMINDS', 'masterminds/html5 2.', 'PHP earlier than 8.4' ),
		);
	}

	/**
	 * @dataProvider parsers_provider
	 *
	 * @param string $method The parser.
	 * @param string $parser The start of the name shown, with the version of the library.
	 * @param string $reason A part of the reason shown.
	 */
	public function test_html_parser( string $method, string $parser, string $reason ): void {
		$info = \NUNIL\Nunil_Admin_Support_Box::html_parser( $method );
		$this->assertStringStartsWith( $parser, $info['parser'] );
		$this->assertStringContainsString( $reason, $info['reason'] );

		$cell = \NUNIL\Nunil_Admin_Support_Box::html_parser_cell( $method );
		$this->assertStringStartsWith( '<td data-th="Version">' . esc_html( $info['parser'] ) . '<br>', $cell );
	}

	public function test_the_parser_in_use_is_shown_in_the_support_box(): void {
		$info = \NUNIL\Nunil_Admin_Support_Box::html_parser();
		$this->assertSame( \NUNIL\Nunil_Admin_Support_Box::html_parser( $this->expected_method() ), $info );

		ob_start();
		\NUNIL\Nunil_Admin_Support_Box::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( esc_html( $info['parser'] ), $html );

		$text = new ReflectionMethod( \NUNIL\Nunil_Admin_Support_Box::class, 'format_system_informations' );
		nunil_test_accessible( $text );
		$this->assertStringContainsString( $info['parser'] . ' (' . $info['reason'] . ')', (string) $text->invoke( null ) );
	}
}
