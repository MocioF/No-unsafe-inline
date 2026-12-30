<?php declare(strict_types=1);
/**
 * Mutation XSS: content inert in the page of WordPress must not become active in the page
 * written by the plugin (1.4.0).
 *
 * - Dom\HTMLDocument: <math><mtext><table><mglyph><style><img onerror> is inert in the
 *   browsers (the <style> is raw text), but written again the <style> moves out of the table
 *   and the image becomes active. The output is checked on the pages with <math>: the page
 *   goes as it came.
 * - Masterminds: <svg><![CDATA[</svg><img onerror>]]></svg> is text in the browsers, but
 *   libxml wrote the CDATA section as it was. The CDATA sections are written as text.
 */
final class Nunil_Output_CheckTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'no_unsafe_inline_check_output' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private static function page( string $body ): string {
		return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>t</title><script>var a = 1;</script></head><body>'
			. $body . '<p id="end">end</p></body></html>';
	}

	private static function manipulated( string $html ): string {
		$parser = \NUNIL\Nunil_Capture::detect_method();
		$dom    = new \NUNIL\Nunil_Manipulate_DOM();
		if ( 'MASTERMINDS' === $parser ) {
			$html5 = new ReflectionProperty( \NUNIL\Nunil_Capture::class, 'html5' );
			nunil_test_accessible( $html5 );
			$html5->setValue(
				$dom,
				new \Masterminds\HTML5(
					array(
						'encode_entities' => false,
						'disable_html_ns' => true,
					)
				)
			);
		}
		$dom->load_html( $html );
		$dom->get_local_csp();
		return strval( $dom->get_manipulated() );
	}

	/**
	 * The <img> elements with an onerror attribute, as an HTML5 parser reads the page
	 *
	 * Dom\HTMLDocument with PHP 8.4 (it parses as the browsers), Masterminds before. The
	 * comparison in the browsers is done by the harness of the phase 6 (not in the suite).
	 *
	 * @param string $html The page.
	 * @return int
	 */
	private static function active_images( string $html ): int {
		if ( class_exists( '\Dom\HTMLDocument' ) ) {
			$document = \Dom\HTMLDocument::createFromString( $html, LIBXML_NOERROR );
			$xpath    = new \Dom\XPath( $document );
		} else {
			$html5    = new \Masterminds\HTML5( array( 'disable_html_ns' => true ) );
			$document = $html5->loadHTML( $html );
			$xpath    = new \DOMXPath( $document );
		}
		$nodes = $xpath->query( "//*[local-name()='img'][@onerror]" );
		return $nodes ? $nodes->length : 0;
	}

	private static function mxss_logs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nunil_logs WHERE message LIKE '%mutation XSS%'" );
	}

	/**
	 * The vectors: none may give an active image in the output.
	 *
	 * @return array<string, array{string}>
	 */
	public function vectors(): array {
		return array(
			'math mglyph'      => array( '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>' ),
			'math form'        => array( '<form><math><mtext></form><form><mglyph><style></math><img src=x onerror=alert(1)>' ),
			'svg CDATA'        => array( '<svg><![CDATA[</svg><img src=x onerror=alert(1)>]]></svg>' ),
			'math CDATA'       => array( '<math><mtext><![CDATA[</mtext></math><img src=x onerror=alert(1)>]]></mtext></math>' ),
			'svg CDATA (WP)'   => array( '<svg><![CDATA[</svg><img src=x onerror=alert(1)>]]&gt;</svg>' ),
			'xmp with table'   => array( '<xmp><table><tr><td>a</td></tr></table><img src=x onerror=alert(1)></xmp>' ),
			'style with body'  => array( '<style><body><img src=x onerror=alert(1)></style>' ),
			'title with body'  => array( '<title><body><img src=x onerror=alert(1)></title>' ),
		);
	}

	/**
	 * @dataProvider vectors
	 * @param string $body The inert content.
	 * @return void
	 */
	public function test_inert_content_stays_inert( string $body ): void {
		$html = self::page( $body );
		$this->assertSame( 0, self::active_images( $html ), 'The vector is inert in the page.' );
		$this->assertSame( 0, self::active_images( self::manipulated( $html ) ) );
	}

	public function test_divergent_content_is_removed_from_the_page(): void {
		if ( 'PHP_DOM_HTMLDOC' !== \NUNIL\Nunil_Capture::detect_method() ) {
			$this->markTestSkipped( 'Only Dom\HTMLDocument writes this vector as active content.' );
		}
		global $wpdb;
		$html   = self::page( '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>' );
		$before = self::mxss_logs();
		$output = self::manipulated( $html );

		// The page written by the plugin, not the page as it came, without the active image.
		$this->assertNotSame( $html, $output );
		$this->assertSame( 0, self::active_images( $output ) );
		$this->assertSame( $before + 1, self::mxss_logs() );
		$this->assertSame( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nunil_logs WHERE message LIKE '%that content has been removed from the page%'" ) );
	}

	public function test_math_without_divergence_is_manipulated(): void {
		$html   = self::page( '<math><mi>x</mi><mo>=</mo><mn>1</mn></math><svg viewBox="0 0 1 1"><path d="M0 0h1v1z"/></svg>' );
		$before = self::mxss_logs();
		$output = self::manipulated( $html );

		$this->assertNotSame( $html, $output );
		$this->assertStringContainsString( '<mi>x</mi>', $output );
		$this->assertSame( $before, self::mxss_logs() );
	}

	public function test_the_check_runs_only_with_math(): void {
		$parsers = array();
		add_filter(
			'no_unsafe_inline_check_output',
			function ( $needed, $parser ) use ( &$parsers ) {
				$parsers[] = array( $needed, $parser );
				return $needed;
			},
			10,
			2
		);
		self::manipulated( self::page( '<svg><path d="M0 0"/></svg><script>/* <![CDATA[ */ var b = 2; /* ]]> */</script>' ) );
		self::manipulated( self::page( '<MATH><mi>x</mi></MATH>' ) );

		$this->assertSame(
			array(
				array( false, \NUNIL\Nunil_Capture::detect_method() ),
				array( true, \NUNIL\Nunil_Capture::detect_method() ),
			),
			$parsers
		);
	}

	public function test_the_filter_can_skip_the_check(): void {
		if ( 'PHP_DOM_HTMLDOC' !== \NUNIL\Nunil_Capture::detect_method() ) {
			$this->markTestSkipped( 'Only Dom\HTMLDocument writes this vector as active content.' );
		}
		add_filter( 'no_unsafe_inline_check_output', '__return_false' );
		$output = self::manipulated( self::page( '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>' ) );

		$this->assertSame( 1, self::active_images( $output ) );
	}

	/**
	 * libxml writes the URL attributes percent-encoded (Masterminds): a javascript: URL with
	 * spaces is the same URL for the browsers, not a divergence (it sent the page without nonces).
	 *
	 * @return void
	 */
	public function test_javascript_urls_with_spaces_are_not_divergent(): void {
		$html   = self::page( '<math><mi>x</mi></math><a href="javascript: void(0)">a</a><a href=" JavaScript:go(%27a%20b%27)">c</a><form action="javascript:go(\'a b\')"><button>b</button></form>' );
		$before = self::mxss_logs();
		self::manipulated( $html );

		$this->assertSame( $before, self::mxss_logs() );
	}


	/**
	 * The code of a javascript: URL, as the browsers read it.
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public function javascript_urls(): array {
		return array(
			'plain'               => array( 'javascript:void(0)', 'void(0)' ),
			'space after colon'   => array( 'javascript: void(0)', ' void(0)' ),
			'written by libxml'   => array( 'javascript:%20void(0)', ' void(0)' ),
			'case and spaces'     => array( "  JavaScript:go('a b') ", "go('a b')" ),
			'controls at start'   => array( "\x01\x1fjavascript:a", 'a' ),
			'tab in the scheme'   => array( "java\tscr\nipt:a", 'a' ),
			'encoded scheme'      => array( 'java%73cript:a', null ),
			'space in the scheme' => array( 'java script:a', null ),
			'other URL'           => array( 'https://example.org/?javascript:a', null ),
		);
	}

	/**
	 * @dataProvider javascript_urls
	 * @param string      $value The value of the attribute.
	 * @param string|null $code  The code run by the browsers.
	 * @return void
	 */
	public function test_javascript_url_code( string $value, ?string $code ): void {
		$method = new ReflectionMethod( \NUNIL\Nunil_Manipulate_DOM::class, 'javascript_url_code' );
		nunil_test_accessible( $method );
		$this->assertSame( $code, $method->invoke( null, $value ) );
	}

}
