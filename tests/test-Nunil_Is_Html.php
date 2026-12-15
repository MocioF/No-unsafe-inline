<?php declare(strict_types=1);
/**
 * Detection of HTML output (No_Unsafe_Inline_Public::is_html()).
 *
 * Since 1.4.0 is_html() looks for the first tag instead of comparing the whole output with
 * wp_strip_all_tags(): the result has to be the same for every string.
 */
final class Nunil_Is_HtmlTest extends \WP_UnitTestCase {

	/**
	 * Calls is_html().
	 *
	 * @param string $text The string.
	 * @return bool
	 */
	private static function is_html( string $text ): bool {
		$public = new \NUNIL\publc\No_Unsafe_Inline_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$method = new ReflectionMethod( $public, 'is_html' );
		nunil_test_accessible( $method );
		return (bool) $method->invoke( $public, $text );
	}

	/**
	 * The test used before 1.4.0, as reference.
	 *
	 * @param string $text The string.
	 * @return bool
	 */
	private static function reference( string $text ): bool {
		json_decode( $text );
		if ( json_last_error() === JSON_ERROR_NONE ) {
			return false;
		}
		if ( 0 === strpos( $text, '<?xml' ) ) {
			return false;
		}
		return wp_strip_all_tags( $text ) !== trim( $text );
	}

	/**
	 * Strings with a known result.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function provide_strings(): array {
		return array(
			'page'                  => array( "<!DOCTYPE html>\n<html><head></head><body>x</body></html>", true ),
			'fragment'              => array( 'text <b>bold</b>', true ),
			'json'                  => array( '{"a":"<b>"}', false ),
			'xml'                   => array( '<?xml version="1.0"?><rss></rss>', false ),
			'plain text'            => array( 'plain text', false ),
			'less than and space'   => array( 'a < b', false ),
			'less than at the end'  => array( 'a <', true ),
			'less than and digit'   => array( '1<2', true ),
			'less than and newline' => array( "a <\nb", false ),
			'empty'                 => array( '', false ),
			'nul inside'            => array( "a\0b", true ),
			'nul at the end'        => array( "ab\0", false ),
		);
	}

	/**
	 * @dataProvider provide_strings
	 */
	public function test_known_strings( string $text, bool $expected ): void {
		$this->assertSame( $expected, self::is_html( $text ) );
		$this->assertSame( self::reference( $text ), self::is_html( $text ) );
	}

	public function test_random_strings_match_the_reference(): void {
		$alphabet = array( '<', '>', 'a', ' ', "\t", "\n", "\r", "\v", "\f", "\0", '"', "'", '/', '!', '?', '1', '-', '{', '}', ':', "\xc3\xa0", 's', 'c', 'r', 'i', 'p', 't' );
		mt_srand( 20261213 );
		for ( $n = 0; $n < 20000; $n++ ) {
			$length = mt_rand( 0, 12 );
			$text   = '';
			for ( $i = 0; $i < $length; $i++ ) {
				$text .= $alphabet[ mt_rand( 0, count( $alphabet ) - 1 ) ];
			}
			$this->assertSame( self::reference( $text ), self::is_html( $text ), (string) wp_json_encode( $text ) );
		}
	}

	public function test_benchmark_pages_are_html(): void {
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		foreach ( array( 'small', 'medium', 'large' ) as $page ) {
			$html = Nunil_Bench_Fixtures::html( $page, 300 );
			$this->assertTrue( self::is_html( $html ) );
			$this->assertTrue( self::reference( $html ) );
		}
	}
}
