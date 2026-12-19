<?php declare(strict_types=1);
/**
 * Tags captured for each directive (NUNIL\Nunil_Captured_Tags) and matching of the needed attributes.
 */
final class Nunil_Captured_TagsTest extends \WP_UnitTestCase {

	const PAGE = '<!DOCTYPE html><html><head><meta charset="utf-8"><base href="https://base.example.org/dir/"><title>T</title>'
		. '<link rel="shortcut icon" href="https://cdn.example.org/favicon.ico">'
		. '<link rel="Alternate Stylesheet" href="https://cdn.example.org/alt.css">'
		. '<link rel="modulepreload" href="https://cdn.example.org/module.js">'
		. '<link rel="preload" as="fetch" href="https://api.example.org/data.json" crossorigin>'
		. '<link rel="prefetch" href="https://next.example.org/page.html">'
		. '<link rel="prefetch" as="image" href="https://img.example.org/next.png">'
		. '<link rel="prerender" href="https://next.example.org/other.html">'
		. '<link rel="canonical" href="https://example.org/canonical">'
		. '</head><body>'
		. '<form><input type="image" src="https://img.example.org/submit.png" alt="Send"></form>'
		. '<a href="https://example.org/" ping="https://ping.example.org/track">Link</a>'
		. '<a href="https://example.org/2" ping=" https://ping.example.org/one	https://ping2.example.org/two ">Link</a>'
		. '<map name="m"><area shape="rect" coords="0,0,1,1" href="https://example.org/3" ping="https://ping3.example.org/area"></map>'
		. '<video src="https://media.example.org/movie.mp4" poster="https://img.example.org/poster.jpg"></video>'
		. '<video poster="https://img.example.org/poster2.jpg"><source src="https://media.example.org/movie2.webm" type="video/webm"></video>'
		. '<iframe src="https://frame.example.org/embed"></iframe>'
		. '<form action="https://forms.example.org/submit" method="post"><input type="text" name="q">'
		. '<button type="submit" formaction="https://forms2.example.org/alt">Alt</button>'
		. '<input type="submit" formaction="https://forms3.example.org/other" value="Other"></form>'
		. '<form action="javascript:void(0)"></form><form action="mailto:info@example.org"></form><form></form>'
		. '</body></html>';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$options = (array) get_option( 'no-unsafe-inline' );
		foreach ( array( 'script-src', 'style-src', 'img-src', 'connect-src', 'media-src', 'frame-src', 'child-src', 'form-action', 'base-uri' ) as $directive ) {
			$options[ $directive . '_enabled' ] = 1;
		}
		update_option( 'no-unsafe-inline', $options );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Returns the captured external sources as "directive tagname url".
	 *
	 * @return array<string>
	 */
	private function capture_page(): array {
		global $wpdb;
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( self::PAGE );
		$capture->capture_tags( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );
		$rows = $wpdb->get_results( 'SELECT `directive`, `tagname`, `src_attrib` FROM ' . $wpdb->prefix . 'nunil_external_scripts' );
		$list = array();
		foreach ( (array) $rows as $row ) {
			$list[] = $row->directive . ' ' . $row->tagname . ' ' . $row->src_attrib;
		}
		sort( $list );
		return $list;
	}

	public function test_captured_sources(): void {
		$list = $this->capture_page();
		foreach ( array(
			'img-src link https://cdn.example.org/favicon.ico',
			'style-src link https://cdn.example.org/alt.css',
			'script-src link https://cdn.example.org/module.js',
			'connect-src link https://api.example.org/data.json',
			'connect-src link https://next.example.org/page.html',
			'connect-src link https://next.example.org/other.html',
			'img-src link https://img.example.org/next.png',
			'img-src input https://img.example.org/submit.png',
			'connect-src a https://ping.example.org/track',
			'connect-src a https://ping.example.org/one',
			'connect-src a https://ping2.example.org/two',
			'connect-src area https://ping3.example.org/area',
			'media-src video https://media.example.org/movie.mp4',
			'img-src video https://img.example.org/poster.jpg',
			'media-src video https://media.example.org/movie2.webm',
			'img-src video https://img.example.org/poster2.jpg',
			'frame-src iframe https://frame.example.org/embed',
			'child-src iframe https://frame.example.org/embed',
			'form-action form https://forms.example.org/submit',
			'form-action button https://forms2.example.org/alt',
			'form-action input https://forms3.example.org/other',
			'base-uri base https://base.example.org/dir/',
			'form-action form mailto:info@example.org',
		) as $expected ) {
			$this->assertContains( $expected, $list );
		}
		foreach ( $list as $source ) {
			$this->assertCount( 3, preg_split( '/\s+/', $source ), 'A ping attribute is a list of URLs: ' . $source );
			$this->assertStringNotContainsString( 'javascript:', $source, 'javascript: URLs are not sources' );
			$this->assertStringNotContainsString( 'canonical', $source, 'Links that do not fetch resources must not be captured' );
		}
	}

	public function test_prefetch_with_a_type_is_captured_only_under_its_directive(): void {
		$list = $this->capture_page();
		$this->assertContains( 'img-src link https://img.example.org/next.png', $list );
		$this->assertNotContains( 'connect-src link https://img.example.org/next.png', $list );
	}

	public function test_a_node_is_captured_once_for_each_directive(): void {
		$list = $this->capture_page();
		$this->assertSame( count( $list ), count( array_unique( $list ) ) );
		$this->assertCount( 2, preg_grep( '/^(media|img)-src video https:\/\/[a-z.]+\/(movie\.mp4|poster\.jpg)$/', $list ) );
	}

	/**
	 * @dataProvider xpathProvider
	 */
	public function test_xpath_selects_the_same_nodes( string $tagname, array $needed, array $expected_hrefs ): void {
		$tag = new \NUNIL\Nunil_HTML_Tag( 'img-src', $tagname, 'link' === $tagname ? 'href' : 'ping', $needed, null, false );

		$ref = new ReflectionClass( \NUNIL\Nunil_Manipulate_DOM::class );
		$dom = $ref->newInstanceWithoutConstructor();

		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( self::PAGE );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $doc );
		$found = array();
		foreach ( $xpath->query( $dom->build_xpath_query( $tag ) ) as $node ) {
			$found[] = $node->getAttribute( 'link' === $tagname ? 'href' : 'ping' );
		}
		$this->assertSame( $expected_hrefs, $found );
	}

	public function xpathProvider(): array {
		return array(
			'rel keyword'                => array( 'link', array( array( 'rel' => 'icon' ) ), array( 'https://cdn.example.org/favicon.ico' ) ),
			'rel keyword, any case'      => array( 'link', array( array( 'rel' => 'stylesheet' ) ), array( 'https://cdn.example.org/alt.css' ) ),
			'rel and as'                 => array( 'link', array( array( 'rel' => 'preload' ), array( 'as' => 'fetch' ) ), array( 'https://api.example.org/data.json' ) ),
			'rel is not a substring'     => array( 'link', array( array( 'rel' => 'load' ) ), array() ),
			'any value'                  => array( 'a', array( array( 'ping' => '*' ) ), array( 'https://ping.example.org/track', " https://ping.example.org/one\thttps://ping2.example.org/two " ) ),
			'without an attribute'       => array( 'link', array( array( 'rel' => 'prefetch' ), array( 'as' => '!*' ) ), array( 'https://next.example.org/page.html' ) ),
		);
	}

	/**
	 * <script> elements, and whether browsers run them.
	 */
	public function scriptProvider(): array {
		return array(
			'no type'                  => array( '<script>a()</script>', true ),
			'empty type'               => array( '<script type="">a()</script>', true ),
			'text/javascript'          => array( '<script type="text/javascript">a()</script>', true ),
			'upper case, spaces'       => array( '<script type=" Text/JavaScript ">a()</script>', true ),
			'application/javascript'   => array( '<script type="application/javascript">a()</script>', true ),
			'module'                   => array( '<script type="module">a()</script>', true ),
			'importmap'                => array( '<script type="importmap">{"imports":{}}</script>', true ),
			'speculationrules'         => array( '<script type="speculationrules">{"prerender":[]}</script>', true ),
			'language'                 => array( '<script language="JavaScript1.2">a()</script>', true ),
			'empty language'           => array( '<script language="">a()</script>', true ),
			'type wins over language'  => array( '<script type="text/javascript" language="vbscript">a()</script>', true ),
			'ld+json'                  => array( '<script type="application/ld+json">{"@context":"https://schema.org"}</script>', false ),
			'text/template'            => array( '<script type="text/template"><div></div></script>', false ),
			'text/html'                => array( '<script type="text/html"><div></div></script>', false ),
			'parameters'               => array( '<script type="text/javascript; charset=utf-8">a()</script>', false ),
			'unknown language'         => array( '<script language="vbscript">a()</script>', false ),
			'external data block'      => array( '<script type="text/x-template" src="https://cdn.example.org/t.html"></script>', false ),
		);
	}

	/**
	 * @dataProvider scriptProvider
	 */
	public function test_data_blocks_are_not_captured( string $script, bool $run ): void {
		global $wpdb;
		$page    = '<!DOCTYPE html><html><head><title>T</title>' . $script . '</head><body></body></html>';
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( $page );
		$capture->capture_tags( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );
		$count = intval( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "nunil_inline_scripts WHERE tagname = 'script'" ) )
			+ intval( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "nunil_external_scripts WHERE tagname = 'script'" ) );
		$this->assertSame( $run ? 1 : 0, $count );

		// The XPath query used to change the page selects the same elements.
		$ref = new ReflectionClass( \NUNIL\Nunil_Manipulate_DOM::class );
		$dom = $ref->newInstanceWithoutConstructor();
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( $page );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $doc );
		$found = 0;
		foreach ( \NUNIL\Nunil_Captured_Tags::get_captured_tags() as $tag ) {
			if ( 'script' === $tag->get_name() ) {
				$found += $xpath->query( $dom->build_xpath_query( $tag ) )->length;
			}
		}
		$found += $xpath->query( '//script[not(@src) and ' . $this->script_run_condition() . ']' )->length;
		$this->assertSame( $run ? 1 : 0, $found );
	}

	private function script_run_condition(): string {
		$method = new ReflectionMethod( \NUNIL\Nunil_Capture::class, 'xpath_script_run_condition' );
		nunil_test_accessible( $method );
		return $method->invoke( null );
	}
}
