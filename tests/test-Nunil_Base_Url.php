<?php declare(strict_types=1);
/**
 * Base URL used to resolve the relative URLs of the page (1.4.0): <base href> or the URL
 * of the request.
 */

/**
 * Exposes the protected methods of the capture.
 */
final class Nunil_Base_Url_Capture extends \NUNIL\Nunil_Capture {

	public function absolute( string $url ): string {
		return $this->conv_to_absolute_url( $url );
	}

	public function base(): string {
		return $this->get_base_url();
	}
}

final class Nunil_Base_UrlTest extends \WP_UnitTestCase {

	/**
	 * Values of $_SERVER changed by the tests.
	 *
	 * @var array<string, mixed>
	 */
	private $server = array();

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		foreach ( array( 'HTTP_HOST', 'REQUEST_URI', 'HTTPS' ) as $key ) {
			$this->server[ $key ] = $_SERVER[ $key ] ?? null;
		}
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = '/blog/post/?p=1';
		unset( $_SERVER['HTTPS'] );
	}

	public function tear_down(): void {
		foreach ( $this->server as $key => $value ) {
			if ( null === $value ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}
		remove_all_filters( 'no_unsafe_inline_base_url' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * A capture object with the page loaded.
	 *
	 * @param string $head Content of <head>.
	 * @return Nunil_Base_Url_Capture
	 */
	private static function capture( string $head = '' ): Nunil_Base_Url_Capture {
		$capture = new Nunil_Base_Url_Capture();
		$capture->load_html( '<!DOCTYPE html><html><head>' . $head . '<title>t</title></head><body><p>x</p></body></html>' );
		return $capture;
	}

	/**
	 * Relative URLs resolved against the URL of the request.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function relative_urls(): array {
		return array(
			'path-relative'   => array( 'js/a.js', 'http://example.org/blog/post/js/a.js' ),
			'dot segments'    => array( '../a.js', 'http://example.org/blog/a.js' ),
			'root-relative'   => array( '/a.js', 'http://example.org/a.js' ),
			'scheme-relative' => array( '//cdn.example.net/a.js', 'http://cdn.example.net/a.js' ),
			'absolute'        => array( 'https://cdn.example.net/a.js', 'https://cdn.example.net/a.js' ),
			'query only'      => array( '?v=2', 'http://example.org/blog/post/?v=2' ),
		);
	}

	/**
	 * @dataProvider relative_urls
	 */
	public function test_request_url( string $url, string $expected ): void {
		$capture = self::capture();
		$this->assertSame( 'http://example.org/blog/post/?p=1', $capture->base() );
		$this->assertSame( $expected, $capture->absolute( $url ) );
	}

	public function test_https_request(): void {
		$_SERVER['HTTPS'] = 'on';
		$capture          = self::capture();
		$this->assertSame( 'https://example.org/blog/post/js/a.js', $capture->absolute( 'js/a.js' ) );
		$this->assertSame( 'https://cdn.example.net/a.js', $capture->absolute( '//cdn.example.net/a.js' ) );
	}

	public function test_base_href_absolute(): void {
		$capture = self::capture( '<base href="https://cdn.example.net/assets/">' );
		$this->assertSame( 'https://cdn.example.net/assets/', $capture->base() );
		$this->assertSame( 'https://cdn.example.net/assets/js/a.js', $capture->absolute( 'js/a.js' ) );
		$this->assertSame( 'https://cdn.example.net/a.js', $capture->absolute( '/a.js' ) );
		$this->assertSame( 'https://other.example.net/a.js', $capture->absolute( '//other.example.net/a.js' ) );
	}

	public function test_base_href_relative(): void {
		$capture = self::capture( '<base href="/static/">' );
		$this->assertSame( 'http://example.org/static/js/a.js', $capture->absolute( 'js/a.js' ) );
	}

	public function test_first_base_with_href_wins(): void {
		$capture = self::capture( '<base target="_blank"><base href="https://one.example.net/"><base href="https://two.example.net/">' );
		$this->assertSame( 'https://one.example.net/a.js', $capture->absolute( 'a.js' ) );
	}

	public function test_base_not_http_is_ignored(): void {
		$capture = self::capture( '<base href="javascript:alert(1)">' );
		$this->assertSame( 'http://example.org/blog/post/a.js', $capture->absolute( 'a.js' ) );

		$capture = self::capture( '<base href="data:text/html,x">' );
		$this->assertSame( 'http://example.org/blog/post/a.js', $capture->absolute( 'a.js' ) );
	}

	public function test_new_document_resets_the_base(): void {
		$capture = self::capture( '<base href="https://cdn.example.net/">' );
		$this->assertSame( 'https://cdn.example.net/a.js', $capture->absolute( 'a.js' ) );
		$capture->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body></body></html>' );
		$this->assertSame( 'http://example.org/blog/post/a.js', $capture->absolute( 'a.js' ) );
	}

	public function test_without_request_uses_home_url(): void {
		unset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] );
		$capture = self::capture();
		$this->assertSame( home_url( '/a.js' ), $capture->absolute( '/a.js' ) );
	}

	public function test_filter(): void {
		add_filter(
			'no_unsafe_inline_base_url',
			function ( $base, $document ) {
				return 'http://example.org/blog/post/' === substr( $document, 0, 29 ) ? 'https://filtered.example.net/x/' : $base;
			},
			10,
			2
		);
		$this->assertSame( 'https://filtered.example.net/x/a.js', self::capture()->absolute( 'a.js' ) );
	}
}
