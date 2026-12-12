<?php declare(strict_types=1);
/**
 * Tags captured for each directive (NUNIL\Nunil_Captured_Tags) and matching of the needed attributes.
 */
final class Nunil_Captured_TagsTest extends \WP_UnitTestCase {

	const PAGE = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title>'
		. '<link rel="shortcut icon" href="https://cdn.example.org/favicon.ico">'
		. '<link rel="Alternate Stylesheet" href="https://cdn.example.org/alt.css">'
		. '<link rel="modulepreload" href="https://cdn.example.org/module.js">'
		. '<link rel="preload" as="fetch" href="https://api.example.org/data.json" crossorigin>'
		. '<link rel="prefetch" href="https://next.example.org/page.html">'
		. '<link rel="canonical" href="https://example.org/canonical">'
		. '</head><body>'
		. '<form><input type="image" src="https://img.example.org/submit.png" alt="Send"></form>'
		. '<a href="https://example.org/" ping="https://ping.example.org/track">Link</a>'
		. '<a href="https://example.org/2" ping=" https://ping.example.org/one	https://ping2.example.org/two ">Link</a>'
		. '<map name="m"><area shape="rect" coords="0,0,1,1" href="https://example.org/3" ping="https://ping3.example.org/area"></map>'
		. '<video src="https://media.example.org/movie.mp4" poster="https://img.example.org/poster.jpg"></video>'
		. '<video poster="https://img.example.org/poster2.jpg"><source src="https://media.example.org/movie2.webm" type="video/webm"></video>'
		. '<iframe src="https://frame.example.org/embed"></iframe>'
		. '</body></html>';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$options = (array) get_option( 'no-unsafe-inline' );
		foreach ( array( 'script-src', 'style-src', 'img-src', 'connect-src', 'prefetch-src', 'media-src', 'frame-src', 'child-src' ) as $directive ) {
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
			'prefetch-src link https://next.example.org/page.html',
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
		) as $expected ) {
			$this->assertContains( $expected, $list );
		}
		foreach ( $list as $source ) {
			$this->assertCount( 3, preg_split( '/\s+/', $source ), 'A ping attribute is a list of URLs: ' . $source );
			$this->assertStringNotContainsString( 'canonical', $source, 'Links that do not fetch resources must not be captured' );
		}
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
		);
	}
}
