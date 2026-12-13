<?php declare(strict_types=1);
/**
 * Normalization of the page URLs recorded in the occurrences (1.4.0).
 */

use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Lib_Utils as Utils;

final class Nunil_Normalize_Page_UrlTest extends \WP_UnitTestCase {

	public function tear_down(): void {
		remove_all_filters( 'no_unsafe_inline_tracking_params' );
		remove_all_filters( 'no_unsafe_inline_page_url' );
		parent::tear_down();
	}

	/**
	 * URLs and their normalized form.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function urls(): array {
		return array(
			'unchanged'                  => array( 'https://example.org/page/?a=1&b=2', 'https://example.org/page/?a=1&b=2' ),
			'scheme and host lowercased' => array( 'HTTPS://Example.ORG/Page/', 'https://example.org/Page/' ),
			'path case kept'             => array( 'https://example.org/Pagina', 'https://example.org/Pagina' ),
			'default port http'          => array( 'http://example.org:80/a', 'http://example.org/a' ),
			'default port https'         => array( 'https://example.org:443/a', 'https://example.org/a' ),
			'other port kept'            => array( 'https://example.org:8443/a', 'https://example.org:8443/a' ),
			'port 80 on https kept'      => array( 'https://example.org:80/a', 'https://example.org:80/a' ),
			'ipv6 default port'          => array( 'https://[::1]:443/a', 'https://[::1]/a' ),
			'fragment'                   => array( 'https://example.org/a#section', 'https://example.org/a' ),
			'utm only'                   => array( 'https://example.org/?utm_source=x&utm_medium=y', 'https://example.org/' ),
			'utm among others'           => array( 'https://example.org/?p=5&utm_source=x&lang=it', 'https://example.org/?p=5&lang=it' ),
			'click ids'                  => array( 'https://example.org/a?fbclid=1&gclid=2&msclkid=3&srsltid=4&_gl=5', 'https://example.org/a' ),
			'name case-insensitive'      => array( 'https://example.org/a?UTM_Source=x&FbClId=1&q=A', 'https://example.org/a?q=A' ),
			'encoded name'               => array( 'https://example.org/a?utm%5Fsource=x&q=1', 'https://example.org/a?q=1' ),
			'similar names kept'         => array( 'https://example.org/a?utm=1&my_utm_source=2&gclidx=3', 'https://example.org/a?utm=1&my_utm_source=2&gclidx=3' ),
			'parameter without value'    => array( 'https://example.org/a?fbclid&x', 'https://example.org/a?x' ),
			'empty pairs and query'      => array( 'https://example.org/a?&&', 'https://example.org/a' ),
			'encoding kept'              => array( 'https://example.org/caf%C3%A9?q=%20a&utm_id=1', 'https://example.org/caf%C3%A9?q=%20a' ),
			'userinfo kept'              => array( 'https://User@Example.org/', 'https://User@example.org/' ),
			'no path'                    => array( 'https://Example.org?utm_source=x', 'https://example.org' ),
			'empty'                      => array( '', '' ),
			'not absolute'               => array( '/a?utm_source=x&b=1#f', '/a?b=1' ),
		);
	}

	/**
	 * @dataProvider urls
	 */
	public function test_normalize( string $url, string $expected ): void {
		$this->assertSame( $expected, Utils::normalize_page_url( $url ) );
	}

	public function test_tracking_params_filter(): void {
		add_filter(
			'no_unsafe_inline_tracking_params',
			function ( $params ) {
				$params[] = 'ref';
				$params[] = 'pk_*';
				return array_diff( $params, array( 'fbclid' ) );
			}
		);
		$this->assertSame( 'https://example.org/?fbclid=1', Utils::normalize_page_url( 'https://example.org/?ref=a&pk_campaign=b&fbclid=1&utm_source=c' ) );
	}

	public function test_page_url_filter(): void {
		add_filter(
			'no_unsafe_inline_page_url',
			function ( $url, $original ) {
				return $url . '|' . $original;
			},
			10,
			2
		);
		$this->assertSame( 'https://example.org/|https://Example.org/#x', Utils::normalize_page_url( 'https://Example.org/#x' ) );
	}

	public function test_occurrences_use_the_normalized_url(): void {
		global $wpdb;
		\NUNIL\no_unsafe_inline_activate( false );

		$id = DB::insert_occ_in_db( 4, 'inline_scripts', 'https://Example.org/a?utm_source=news&p=1' );
		$this->assertGreaterThan( 0, $id, $wpdb->last_error );
		$this->assertSame( 'https://example.org/a?p=1', $wpdb->get_var( $wpdb->prepare( 'SELECT pageurl FROM ' . $wpdb->prefix . 'nunil_occurences WHERE ID = %d', $id ) ) );

		$this->assertSame( $id, DB::get_occ_id( 4, 'inline_scripts', 'https://example.org/a?p=1&fbclid=XYZ' ) );
		$this->assertSame( $id, DB::get_occ_id( 4, 'inline_scripts', 'https://example.org/a?p=1' ) );
		$this->assertNull( DB::get_occ_id( 4, 'inline_scripts', 'https://example.org/a?p=2' ) );
		$this->assertSame( array( "inline_scripts\0" . '4' => $id ), DB::get_occ_ids_for_page( 'https://EXAMPLE.org:443/a?p=1#top' ) );

		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'nunil_occurences' );
		\NUNIL\no_unsafe_inline_deactivate( false );
	}
}
