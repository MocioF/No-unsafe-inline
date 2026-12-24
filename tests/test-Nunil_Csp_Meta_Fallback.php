<?php declare(strict_types=1);
/**
 * CSP too long for the header: reductions and fallback to <meta http-equiv>.
 */
final class Nunil_Csp_Meta_FallbackTest extends \WP_UnitTestCase {

	const PUBLIC_CLASS = '\NUNIL\publc\No_Unsafe_Inline_Public';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Builds a policy with a long script-src.
	 *
	 * @param string $name Header name.
	 * @return string
	 */
	private function policy( string $name ): string {
		$hashes = '';
		for ( $i = 0; $i < 40; $i++ ) {
			$hashes .= " 'sha256-" . base64_encode( hash( 'sha256', (string) $i, true ) ) . "'";
		}
		return $name . ': default-src \'self\'; script-src \'self\'' . $hashes . '; img-src \'self\' https://img.example.org https://cdn.example.org; frame-ancestors \'self\'; report-uri https://example.org/report; ';
	}

	public function test_policy_that_fits_is_sent_unchanged(): void {
		$policy = $this->policy( 'Content-Security-Policy' );
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, 8000, false, 'nonce' );
		$this->assertSame( $policy, $fitted['header'] );
		$this->assertSame( '', $fitted['meta'] );
	}

	public function test_whitespace_removal_is_tried_first(): void {
		$policy = $this->policy( 'Content-Security-Policy' );
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, strlen( $policy ) - 3, false, 'nonce' );
		$this->assertIsString( $fitted['header'] );
		$this->assertStringNotContainsString( '; ', $fitted['header'] );
		$this->assertStringContainsString( 'https://img.example.org', $fitted['header'] );
		$this->assertSame( '', $fitted['meta'] );
	}

	public function test_img_src_is_reduced_second(): void {
		$policy = $this->policy( 'Content-Security-Policy' );
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, strlen( $policy ) - 40, false, 'nonce' );
		$this->assertIsString( $fitted['header'] );
		$this->assertStringContainsString( 'img-src *;', $fitted['header'] );
		$this->assertSame( '', $fitted['meta'] );
	}

	/**
	 * Source lists of img-src and their reduced value.
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public function img_src_lists(): array {
		return array(
			'hosts only'           => array( "'self' https://img.example.org", '*' ),
			'data: and blob: kept' => array( "'self' data: blob: https://img.example.org", '* data: blob:' ),
			'schemes once, lower'  => array( 'DATA: data: https: mediastream:', '* data: https: mediastream:' ),
			'empty'                => array( '', '*' ),
			'none: not reduced'    => array( "'none'", null ),
		);
	}

	/**
	 * Reduced img-src: * and the scheme sources of the directive, none added.
	 *
	 * @dataProvider img_src_lists
	 * @param string      $sources  The source list.
	 * @param string|null $expected The reduced value.
	 * @return void
	 */
	public function test_reduced_img_src( string $sources, ?string $expected ): void {
		$this->assertSame( $expected, call_user_func( array( self::PUBLIC_CLASS, 'reduced_img_src' ), $sources ) );
	}

	public function test_the_scheme_sources_of_img_src_are_kept(): void {
		$policy = str_replace( "img-src 'self' https://img.example.org", "img-src 'self' data: blob: https://img.example.org", $this->policy( 'Content-Security-Policy' ) );
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, strlen( $policy ) - 40, false, 'nonce' );
		$this->assertIsString( $fitted['header'] );
		$this->assertStringContainsString( ';img-src * data: blob:;', $fitted['header'] );
		$this->assertStringContainsString( "default-src 'self';", $fitted['header'], 'Only img-src changes' );
	}

	public function test_img_src_none_is_not_reduced(): void {
		$policy = str_replace( "img-src 'self' https://img.example.org https://cdn.example.org", "img-src 'none'", $this->policy( 'Content-Security-Policy' ) );
		// Too long also after removing the white spaces: img-src is not reduced, the policy goes to the <meta>.
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, strlen( $policy ) - 40, false, 'nonce' );
		$this->assertNull( $fitted['header'] );
		$this->assertStringContainsString( "img-src 'none'", html_entity_decode( $fitted['meta'], ENT_QUOTES ) );
		$this->assertStringNotContainsString( 'img-src *', $fitted['meta'] );
	}

	public function test_enforced_policy_too_long_goes_to_meta(): void {
		$policy = $this->policy( 'Content-Security-Policy' );
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, 100, false, 'nonce' );
		$this->assertNull( $fitted['header'] );
		$this->assertStringStartsWith( '<meta http-equiv="Content-Security-Policy" content="', $fitted['meta'] );
		$this->assertStringContainsString( 'script-src', $fitted['meta'] );
		foreach ( array( 'report-uri', 'frame-ancestors', 'Content-Security-Policy:' ) as $removed ) {
			$this->assertStringNotContainsString( $removed, $fitted['meta'] );
		}
	}

	public function test_report_only_policy_too_long_is_not_deployed(): void {
		$policy = $this->policy( 'Content-Security-Policy-Report-Only' );
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, 100, true, 'nonce' );
		$this->assertNull( $fitted['header'], 'The header is too long and must not be sent' );
		$this->assertSame( '', $fitted['meta'], 'A <meta> policy would be enforced, not report-only' );
	}

	public function test_meta_content_is_escaped(): void {
		$policy = 'Content-Security-Policy: script-src \'self\' https://example.org/"onload="x; ';
		$fitted = call_user_func( array( self::PUBLIC_CLASS, 'fit_csp_in_size' ), $policy, 10, false, 'nonce' );
		$this->assertStringNotContainsString( '"onload="', $fitted['meta'] );
	}

	/**
	 * @dataProvider injectionProvider
	 */
	public function test_meta_is_injected_at_the_beginning_of_head( string $html, string $expected ): void {
		$result = call_user_func( array( self::PUBLIC_CLASS, 'inject_csp_meta' ), $html, '<META>' );
		$this->assertSame( $expected, $result );
	}

	public function injectionProvider(): array {
		return array(
			'plain head'            => array(
				'<html><head><title>T</title></head><body></body></html>',
				'<html><head><META><title>T</title></head><body></body></html>',
			),
			'head with attributes'  => array(
				'<html><head profile="x"><title>T</title></head></html>',
				'<html><head profile="x"><META><title>T</title></head></html>',
			),
			'uppercase head'        => array(
				'<HTML><HEAD><TITLE>T</TITLE></HEAD></HTML>',
				'<HTML><HEAD><META><TITLE>T</TITLE></HEAD></HTML>',
			),
			'after meta charset'    => array(
				"<html><head>\n<meta charset=\"UTF-8\">\n<title>T</title></head></html>",
				"<html><head>\n<meta charset=\"UTF-8\"><META>\n<title>T</title></head></html>",
			),
			'after http-equiv'      => array(
				'<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"><title>T</title></head></html>',
				'<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"><META><title>T</title></head></html>',
			),
			'charset not first'     => array(
				'<html><head><script>x()</script><meta charset="UTF-8"></head></html>',
				'<html><head><META><script>x()</script><meta charset="UTF-8"></head></html>',
			),
			'only the first head'   => array(
				'<html><head></head><body><script>var s = "<head></head>";</script></body></html>',
				'<html><head><META></head><body><script>var s = "<head></head>";</script></body></html>',
			),
			'header is not head'    => array(
				'<html><body><header>H</header></body></html>',
				'<html><body><header>H</header></body></html>',
			),
		);
	}
}
