<?php declare(strict_types=1);
/**
 * Integrity of the whitelisted scripts added by scripts (rows v-capt of the violation reports),
 * written for no-unsafe-inline-fix-style.js in data-nunil-integrity, and their hashes in
 * script-src, in hash mode without 'strict-dynamic'. The browser side is in tests/browser.
 */

use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_Dynamic_Scripts_IntegrityTest extends \WP_UnitTestCase {

	const SHA256 = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';
	const SHA384 = 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB';
	const SRC    = 'https://cdn.example.com/added.js?ver=2';
	const PAGE   = '/a-page/';

	/**
	 * The policy sent by the plugin.
	 *
	 * @var string
	 */
	private $csp = '';

	/**
	 * $_SERVER before the test.
	 *
	 * @var array<string, mixed>
	 */
	private $server = array();

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		update_option(
			'no-unsafe-inline',
			array_merge(
				(array) get_option( 'no-unsafe-inline' ),
				array(
					'script-src_enabled' => 1,
					'script-src_mode'    => 'hash',
					'sri_script'         => 1,
					'sri_sha256'         => 1,
					'sri_sha384'         => 0,
					'use_strict-dynamic' => 0,
				)
			)
		);
		$this->server           = $_SERVER;
		$_SERVER['HTTP_HOST']   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$_SERVER['REQUEST_URI'] = self::PAGE;
	}

	public function tear_down(): void {
		remove_all_filters( 'nunil_output_csp_headers_header_csp' );
		$_SERVER = $this->server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Adds a row of the external resources.
	 *
	 * @param string $tagname   The tag name.
	 * @param bool   $hashes    True to store the hashes.
	 * @param int    $whitelist The whitelist value.
	 * @param string $page      The page of the occurrence ('' for none).
	 * @return int The ID.
	 */
	private static function row( string $tagname = 'v-capt', bool $hashes = true, int $whitelist = 1, string $page = self::PAGE ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'nunil_external_scripts',
			array(
				'directive'  => 'script-src',
				'tagname'    => $tagname,
				'src_attrib' => self::SRC,
				'sha256'     => $hashes ? self::SHA256 : null,
				'sha384'     => $hashes ? self::SHA384 : null,
				'whitelist'  => $whitelist,
			)
		);
		$id = intval( $wpdb->insert_id );
		if ( '' !== $page ) {
			\NUNIL\Nunil_Lib_Db::insert_occ_in_db( $id, 'external_scripts', self::page_url( $page ) );
		}
		return $id;
	}

	/**
	 * The URL of a page of the test site, as Nunil_Lib_Utils::get_page_url() builds it.
	 *
	 * @param string $path The path.
	 * @return string
	 */
	private static function page_url( string $path ): string {
		return ( is_ssl() ? 'https://' : 'http://' ) . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . $path;
	}

	/**
	 * Runs the pipeline on a page with the <script> of fix-style.js; the policy is in $this->csp.
	 *
	 * @return string The opening tag of the <script> of fix-style.js.
	 */
	private function fix_style_tag(): string {
		wp_cache_flush();
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$output = $public->filter_final_output( '<!DOCTYPE html><html><head><title>T</title><script data-nunil-inline="sha256" data-nunil-style-src="none" data-nunil-script-src="hash" src="/wp-content/plugins/no-unsafe-inline/includes/js/no-unsafe-inline-fix-style.js"></script></head><body></body></html>' );
		$public->output_csp_headers( $output );
		preg_match( '/<script[^>]*fix-style[^>]*>/', $output, $m );
		return $m[0] ?? '';
	}

	/**
	 * The map written in data-nunil-integrity.
	 *
	 * @param string $tag The tag.
	 * @return array<string, string>|null
	 */
	private static function map( string $tag ): ?array {
		// The serializers quote the attribute with " or ' (a value with " is quoted with ').
		if ( 1 !== preg_match( '/data-nunil-integrity=(?:"([^"]*)"|\'([^\']*)\')/', $tag, $m ) ) {
			return null;
		}
		return (array) json_decode( html_entity_decode( '' !== $m[1] ? $m[1] : $m[2], ENT_QUOTES ), true );
	}

	public function test_a_whitelisted_script_of_the_page_gets_its_integrity(): void {
		self::row();
		$tag = $this->fix_style_tag();
		$this->assertSame( array( self::SRC => 'sha256-' . self::SHA256 ), self::map( $tag ), 'Only the algorithms in use' );
		$this->assertStringContainsString( "'sha256-" . self::SHA256 . "'", $this->csp );
		$this->assertStringNotContainsString( 'sha384-', $this->csp );
	}

	public function test_all_the_algorithms_in_use(): void {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'sri_sha384' => 1 ) ) );
		self::row();
		$this->assertSame( array( self::SRC => 'sha256-' . self::SHA256 . ' sha384-' . self::SHA384 ), self::map( $this->fix_style_tag() ) );
	}

	/**
	 * Cases without the integrity: none in the attribute and in the policy.
	 *
	 * @return array<string, array{array<string, mixed>, array<string, mixed>}>
	 */
	public function without_integrity(): array {
		return array(
			'reported in another page' => array( array( 'page' => '/other/' ), array() ),
			'not whitelisted'          => array( array( 'whitelist' => 0 ), array() ),
			'without hashes'           => array( array( 'hashes' => false ), array() ),
			'a script of the HTML'     => array( array( 'tagname' => 'script' ), array() ),
			'strict-dynamic'           => array( array(), array( 'use_strict-dynamic' => 1 ) ),
			'nonce mode'               => array( array(), array( 'script-src_mode' => 'nonce' ) ),
			'without SRI'              => array( array(), array( 'sri_script' => 0 ) ),
		);
	}

	/**
	 * No integrity in these cases.
	 *
	 * @dataProvider without_integrity
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $options Options of the plugin.
	 * @return void
	 */
	public function test_no_integrity( array $row, array $options ): void {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), $options ) );
		self::row( $row['tagname'] ?? 'v-capt', $row['hashes'] ?? true, $row['whitelist'] ?? 1, $row['page'] ?? self::PAGE );
		$tag = $this->fix_style_tag();
		$this->assertNull( self::map( $tag ) );
		$this->assertStringNotContainsString( "'sha256-" . self::SHA256 . "'", $this->csp );
	}

	public function test_no_query_without_candidates(): void {
		$queries = 0;
		$count   = function ( $query ) use ( &$queries ) {
			if ( false !== strpos( $query, 'nunil_occurences' ) ) {
				++$queries;
			}
			return $query;
		};
		add_filter( 'query', $count );
		$this->fix_style_tag();
		remove_filter( 'query', $count );
		$this->assertSame( 0, $queries );
	}
}
