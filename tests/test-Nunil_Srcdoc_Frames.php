<?php declare(strict_types=1);
/**
 * Documents of the srcdoc attributes of the iframes (1.4.0).
 *
 * A srcdoc document has the policy of the page, but the script and the stylesheet that the
 * plugin injects in the page do not reach it. Its contents are captured as those of the page;
 * its whitelisted <script> and <style> get the nonce or their hash, its whitelisted event
 * handlers and style attributes stay in place and are allowed by their hashes, with
 * 'unsafe-hashes'.
 */

use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_Srcdoc_FramesTest extends \WP_UnitTestCase {

	const STYLE = 'h3 { color: rgb(0, 128, 0); }';

	const BODY_STYLE = 'font-family: sans-serif; margin: 12px';

	const H3_STYLE = 'margin: 0 0 8px';

	const ONCLICK = "this.nextElementSibling.textContent='Cliccato!'";

	const INNER_STYLE = 'color: rgb(1, 2, 3)';

	/**
	 * The policy sent by the plugin.
	 *
	 * @var string
	 */
	private $csp = '';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'nunil_output_csp_headers_header_csp' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The srcdoc document: a <style>, two style attributes, an event handler and an iframe
	 * with srcdoc inside.
	 *
	 * @return string
	 */
	private static function srcdoc(): string {
		$inner = '<p style="' . self::INNER_STYLE . '">inner</p>';
		return '<style>' . self::STYLE . '</style>'
			. '<body style="' . self::BODY_STYLE . '"><h3 style="' . self::H3_STYLE . '">Titolo</h3>'
			. '<button onclick="' . self::ONCLICK . '">Clic</button><span></span>'
			. '<iframe srcdoc="' . htmlspecialchars( $inner, ENT_QUOTES ) . '"></iframe></body>';
	}

	private static function page( string $srcdoc ): string {
		return '<!DOCTYPE html><html><head><title>t</title></head><body><p>x</p>'
			. '<iframe sandbox="allow-scripts" srcdoc="' . htmlspecialchars( $srcdoc, ENT_QUOTES ) . '"></iframe></body></html>';
	}

	/**
	 * The parsers that Nunil_Capture::detect_method() can choose with this PHP version.
	 *
	 * Dom\HTMLDocument with PHP 8.4 and later, masterminds/html5 below.
	 *
	 * @return array<string, array{string}>
	 */
	public function parsers(): array {
		if ( version_compare( PHP_VERSION, '8.4.0' ) >= 0 ) {
			return array( 'PHP_DOM_HTMLDOC' => array( 'PHP_DOM_HTMLDOC' ) );
		}
		return array(
			'MASTERMINDS' => array( 'MASTERMINDS' ),
		);
	}

	/**
	 * Makes the object use a parser.
	 *
	 * @param \NUNIL\Nunil_Capture $capture The object.
	 * @param string               $parser  The parser.
	 * @return void
	 */
	private static function use_parser( $capture, string $parser ): void {
		$property = new ReflectionProperty( \NUNIL\Nunil_Capture::class, 'dommethod' );
		nunil_test_accessible( $property );
		$property->setValue( $capture, $parser );
		if ( 'MASTERMINDS' === $parser ) {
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

	private static function capture( string $parser, string $html ): void {
		$capture = new \NUNIL\Nunil_Capture();
		self::use_parser( $capture, $parser );
		$capture->load_html( $html );
		$capture->capture_srcdoc_frames( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );
	}

	private static function whitelist_all(): void {
		global $wpdb;
		foreach ( array( 'inline_scripts', 'event_handlers' ) as $table ) {
			$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'nunil_' . $table . ' SET whitelist = 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		wp_cache_flush();
	}

	/**
	 * The manipulated page and its policy.
	 *
	 * @param string               $parser  The parser.
	 * @param string               $html    The page.
	 * @param array<string, mixed> $options Options of the plugin.
	 * @return array{html: string, sources: array<string, array<string>>}
	 */
	private static function manipulate( string $parser, string $html, array $options = array() ): array {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), $options ) );
		wp_cache_flush();
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		self::use_parser( $dom, $parser );
		$dom->load_html( $html );
		$sources = array();
		foreach ( $dom->get_local_csp() as $local ) {
			$sources[ $local['directive'] ][] = $local['source'];
		}
		return array(
			'html'    => strval( $dom->get_manipulated() ),
			'sources' => $sources,
		);
	}

	private static function hash( string $value, string $algo = 'sha256' ): string {
		return $algo . '-' . base64_encode( hash( $algo, $value, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a CSP hash.
	}

	/**
	 * The srcdoc attribute of the first iframe, decoded.
	 *
	 * @param string $html The page.
	 * @return string
	 */
	private static function srcdoc_of( string $html ): string {
		$this_match = array();
		// libxml writes the value between single quotes when it contains " and not '.
		preg_match( '/<iframe sandbox="allow-scripts" srcdoc=(["\'])(.*?)\1/s', $html, $this_match );
		return html_entity_decode( $this_match[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_contents_of_srcdoc_are_captured( string $parser ): void {
		global $wpdb;
		self::capture( $parser, self::page( self::srcdoc() ) );

		$inline = $wpdb->prefix . 'nunil_inline_scripts';
		$events = $wpdb->prefix . 'nunil_event_handlers';
		foreach ( array( self::STYLE, self::BODY_STYLE, self::H3_STYLE, self::INNER_STYLE ) as $content ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$this->assertSame( 1, intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $inline WHERE script = %s", $content ) ) ), $content );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( 1, intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $events WHERE event_attribute = 'onclick' AND script = %s", self::ONCLICK ) ) ) );
	}

	/**
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_whitelisted_attributes_are_allowed_by_hash_in_nonce_mode( string $parser ): void {
		self::capture( $parser, self::page( self::srcdoc() ) );
		self::whitelist_all();
		$result = self::manipulate( $parser, self::page( self::srcdoc() ), array( 'inline_scripts_mode' => 'nonce' ) );

		$style_src  = $result['sources']['style-src'] ?? array();
		$script_src = $result['sources']['script-src'] ?? array();
		$this->assertContains( 'unsafe-hashes', $style_src );
		$this->assertContains( 'unsafe-hashes', $script_src );
		foreach ( array( self::BODY_STYLE, self::H3_STYLE, self::INNER_STYLE ) as $value ) {
			$this->assertContains( self::hash( $value ), $style_src, $value );
		}
		$this->assertContains( self::hash( self::ONCLICK ), $script_src );
		$this->assertSame( count( $style_src ), count( array_unique( $style_src ) ), 'No duplicated sources' );

		$srcdoc = self::srcdoc_of( $result['html'] );
		$this->assertMatchesRegularExpression( '#<style nonce="[^"]+">' . preg_quote( self::STYLE, '#' ) . '</style>#', $srcdoc, 'The <style> gets the nonce' );
		$this->assertStringContainsString( 'style="' . self::BODY_STYLE . '"', $srcdoc, 'Style attributes left in place' );
		$this->assertStringContainsString( 'onclick="' . self::ONCLICK . '"', $srcdoc, 'Event handlers left in place' );
		$this->assertStringNotContainsString( 'data-nunil', $srcdoc );
	}

	/**
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_hash_mode_keeps_the_srcdoc_and_uses_its_algorithm( string $parser ): void {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'inline_scripts_mode' => 'sha384' ) ) );
		self::capture( $parser, self::page( self::srcdoc() ) );
		self::whitelist_all();
		$source = self::srcdoc();
		$result = self::manipulate( $parser, self::page( $source ), array( 'inline_scripts_mode' => 'sha384' ) );

		$style_src = $result['sources']['style-src'] ?? array();
		$this->assertContains( self::hash( self::STYLE, 'sha384' ), $style_src, 'Hash of the <style>' );
		$this->assertContains( self::hash( self::H3_STYLE, 'sha384' ), $style_src );
		$this->assertContains( self::hash( self::ONCLICK, 'sha384' ), $result['sources']['script-src'] ?? array() );
		$this->assertSame( $source, self::srcdoc_of( $result['html'] ), 'Nothing to write in the srcdoc' );
	}

	/**
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_attributes_not_whitelisted_are_not_allowed( string $parser ): void {
		self::capture( $parser, self::page( self::srcdoc() ) );
		$result = self::manipulate( $parser, self::page( self::srcdoc() ), array( 'inline_scripts_mode' => 'nonce' ) );

		$this->assertNotContains( 'unsafe-hashes', $result['sources']['style-src'] ?? array() );
		$this->assertNotContains( 'unsafe-hashes', $result['sources']['script-src'] ?? array() );
		$this->assertSame( self::srcdoc(), self::srcdoc_of( $result['html'] ) );
	}

	public function test_policy_header_has_unsafe_hashes_and_the_hashes(): void {
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		self::capture( \NUNIL\Nunil_Capture::detect_method(), self::page( self::srcdoc() ) );
		self::whitelist_all();
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$output = $public->filter_final_output( self::page( self::srcdoc() ) );
		$public->output_csp_headers( $output );

		$this->assertMatchesRegularExpression( "/style-src [^;]*'unsafe-hashes'/", $this->csp );
		$this->assertStringContainsString( "'" . self::hash( self::BODY_STYLE ) . "'", $this->csp );
		$this->assertMatchesRegularExpression( "/script-src [^;]*'" . preg_quote( self::hash( self::ONCLICK ), '/' ) . "'/", $this->csp );
	}

	/**
	 * Mutation XSS in a srcdoc document (as in test-Nunil_Output_Check.php for the page): with
	 * Dom\HTMLDocument the image of <math><mtext><table><mglyph><style><img onerror> becomes
	 * active when the srcdoc is written again (with the nonce of its <style>). The image is
	 * removed from the srcdoc, which keeps the nonce.
	 *
	 * @return void
	 */
	public function test_divergent_content_is_removed_from_the_srcdoc(): void {
		if ( version_compare( PHP_VERSION, '8.4.0' ) < 0 ) {
			$this->markTestSkipped( 'Only Dom\HTMLDocument writes this vector as active content.' );
		}
		global $wpdb;
		$srcdoc = '<style>' . self::STYLE . '</style><math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>';
		self::capture( 'PHP_DOM_HTMLDOC', self::page( $srcdoc ) );
		self::whitelist_all();
		$logs   = $wpdb->prefix . 'nunil_logs';
		$before = intval( $wpdb->get_var( "SELECT COUNT(*) FROM $logs WHERE message LIKE '%srcdoc%mutation XSS%'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = self::manipulate( 'PHP_DOM_HTMLDOC', self::page( $srcdoc ), array( 'inline_scripts_mode' => 'nonce' ) );

		$written = self::srcdoc_of( $result['html'] );
		$this->assertMatchesRegularExpression( '#<style nonce="[^"]+">#', $written );
		$document = \Dom\HTMLDocument::createFromString( $written, LIBXML_NOERROR );
		$this->assertSame( 0, $document->querySelectorAll( 'img[onerror]' )->length );
		$this->assertSame( $before + 1, intval( $wpdb->get_var( "SELECT COUNT(*) FROM $logs WHERE message LIKE '%srcdoc%removed from the srcdoc%'" ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * A srcdoc with harmless MathML is written again as usual.
	 *
	 * @dataProvider parsers
	 * @param string $parser The parser.
	 * @return void
	 */
	public function test_srcdoc_with_math_is_manipulated( string $parser ): void {
		$srcdoc = '<style>' . self::STYLE . '</style><math><mi>x</mi></math>';
		self::capture( $parser, self::page( $srcdoc ) );
		self::whitelist_all();
		$result = self::manipulate( $parser, self::page( $srcdoc ), array( 'inline_scripts_mode' => 'nonce' ) );

		$this->assertMatchesRegularExpression( '#<style nonce="[^"]+">#', self::srcdoc_of( $result['html'] ) );
	}

}
