<?php declare(strict_types=1);
/**
 * Whitelist of the external resources in the page (Nunil_Manipulate_DOM): rows of the
 * directive of the tag only; integrity values already in the page; integrity attributes
 * and hashes in the policy.
 */

use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_External_WhitelistTest extends \WP_UnitTestCase {

	const SHA256 = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';
	const SHA384 = 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB';

	/**
	 * The policy sent by the plugin.
	 *
	 * @var string
	 */
	private $csp = '';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'nunil_output_csp_headers_header_csp' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Adds a whitelisted external resource.
	 *
	 * @param string $directive The directive.
	 * @param string $tagname   The tag name.
	 * @param string $src       The URL.
	 * @param bool   $hashes    True to store the hashes.
	 * @return void
	 */
	private static function external( string $directive, string $tagname, string $src, bool $hashes = true ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'nunil_external_scripts',
			array(
				'directive'  => $directive,
				'tagname'    => $tagname,
				'src_attrib' => $src,
				'sha256'     => $hashes ? self::SHA256 : null,
				'sha384'     => $hashes ? self::SHA384 : null,
				'whitelist'  => 1,
			)
		);
	}

	/**
	 * Hash mode for the external scripts.
	 *
	 * @param array<string, mixed> $changes Other options.
	 * @return void
	 */
	private static function hash_mode( array $changes = array() ): void {
		update_option(
			'no-unsafe-inline',
			array_merge(
				(array) get_option( 'no-unsafe-inline' ),
				array(
					'script-src_mode' => 'hash',
					'sri_script'      => 1,
					'sri_sha256'      => 1,
				),
				$changes
			)
		);
	}

	/**
	 * Runs the pipeline on a page and returns the page; the policy is in $this->csp.
	 *
	 * @param string $head The content of <head>.
	 * @return string
	 */
	private function page( string $head ): string {
		wp_cache_flush();
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$output = $public->filter_final_output( '<!DOCTYPE html><html><head><title>T</title>' . $head . '</head><body></body></html>' );
		$public->output_csp_headers( $output );
		return $output;
	}

	/**
	 * The opening tag of the script with that URL.
	 *
	 * @param string $html The page.
	 * @param string $src  The URL.
	 * @return string
	 */
	private static function script_tag( string $html, string $src ): string {
		preg_match( '/<script[^>]*src="' . preg_quote( $src, '/' ) . '"[^>]*>/', $html, $m );
		return $m[0] ?? '';
	}

	public function test_a_url_whitelisted_for_another_directive_does_not_allow_a_script(): void {
		self::external( 'img-src', 'img', 'https://cdn.example.com/x.js' );
		self::external( 'connect-src', 'link', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertNotSame( '', $tag );
		$this->assertStringNotContainsString( 'nonce=', $tag );
		$this->assertStringNotContainsString( 'integrity=', $tag );
	}

	public function test_a_url_whitelisted_for_script_src_allows_the_script(): void {
		self::external( 'img-src', 'img', 'https://cdn.example.com/x.js' );
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertMatchesRegularExpression( '/ nonce="[0-9a-f]+"/', $tag );
		$this->assertStringContainsString( 'integrity="sha256-' . self::SHA256 . '"', $tag );
	}

	public function test_a_report_row_allows_the_resource_of_its_directive(): void {
		self::external( 'script-src', 'v-capt', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertMatchesRegularExpression( '/ nonce="[0-9a-f]+"/', $tag );
	}

	public function test_a_stylesheet_is_checked_with_the_rows_of_style_src(): void {
		self::external( 'script-src', 'script', 'https://cdn.example.com/a.css' );
		$html = $this->page( '<link rel="stylesheet" href="https://cdn.example.com/a.css">' );
		$this->assertStringNotContainsString( 'nonce=', (string) strstr( $html, '<link rel="stylesheet"' ) );

		self::external( 'style-src', 'link', 'https://cdn.example.com/a.css' );
		$html = $this->page( '<link rel="stylesheet" href="https://cdn.example.com/a.css">' );
		$this->assertMatchesRegularExpression( '/<link rel="stylesheet" href="https:\/\/cdn.example.com\/a.css"[^>]* nonce="[0-9a-f]+"/', $html );
	}

	public function test_the_children_of_a_picture_are_checked_with_the_rows_of_img_src(): void {
		self::external( 'img-src', 'picture', 'https://cdn.example.com/a.webp' );
		self::external( 'script-src', 'script', 'https://cdn.example.com/b.jpg' );
		wp_cache_flush();
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>T</title></head><body><picture><source srcset="https://cdn.example.com/a.webp 1x"><img src="https://cdn.example.com/b.jpg"></picture></body></html>' );
		$dom->get_manipulated();

		$rows = new ReflectionProperty( $dom, 'external_rows' );
		nunil_test_accessible( $rows );
		$picture = null;
		foreach ( \NUNIL\Nunil_Captured_Tags::get_captured_tags() as $tag ) {
			if ( 'picture' === $tag->get_name() ) {
				$picture = $tag;
			}
		}
		$this->assertNotNull( $picture );
		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<picture><source srcset="https://cdn.example.com/a.webp 1x"><img src="https://cdn.example.com/b.jpg"></picture>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$node   = $doc->getElementsByTagName( 'picture' )->item( 0 );
		$method = new ReflectionMethod( $dom, 'check_external_whitelist' );
		nunil_test_accessible( $method );
		$found = $method->invoke( $dom, $node, $picture );

		$this->assertCount( 1, $found, 'Only the source of img-src' );
		$this->assertSame( 'https://cdn.example.com/a.webp', $rows->getValue( $dom )[ $found[0] ]->src_attrib );
	}

	public function test_integrity_in_the_page_goes_in_the_policy_only_if_stored(): void {
		self::hash_mode();
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );

		$html = $this->page( '<script src="https://cdn.example.com/x.js" integrity="sha256-' . self::SHA256 . '" crossorigin="use-credentials"></script>' );
		$this->assertStringContainsString( "'sha256-" . self::SHA256 . "'", $this->csp );
		$this->assertStringContainsString( 'integrity="sha256-' . self::SHA256 . '" crossorigin="use-credentials"', self::script_tag( $html, 'https://cdn.example.com/x.js' ), 'Attributes left as they are' );
	}

	public function test_integrity_in_the_page_not_stored_is_not_in_the_policy(): void {
		self::hash_mode();
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$evil = 'sha256-EEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEE=';

		$html = $this->page(
			'<script src="https://cdn.example.com/x.js" integrity="' . $evil . ' sha384-' . self::SHA384 . '?ct=x"></script>'
			. '<script src="https://evil.example.net/x.js" integrity="' . $evil . '"></script>'
		);
		$this->assertStringNotContainsString( $evil, $this->csp, 'An injected integrity value must not allow other scripts' );
		$this->assertStringContainsString( "'sha384-" . self::SHA384 . "'", $this->csp, 'The stored hash, without options' );
		$this->assertStringContainsString( 'integrity="' . $evil . ' sha384-' . self::SHA384 . '?ct=x"', $html );
	}

	public function test_integrity_values_not_valid_are_ignored(): void {
		self::hash_mode();
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$this->page( '<script src="https://cdn.example.com/x.js" integrity="  md5-' . self::SHA256 . ' sha256 ' . self::SHA256 . ' "></script>' );
		$this->assertMatchesRegularExpression( "/ script-src 'self'[^;]*;/", $this->csp );
		$this->assertStringNotContainsString( self::SHA256, $this->csp );
		$this->assertStringNotContainsString( "''", $this->csp );
	}

	public function test_the_integrity_has_the_stored_hashes_of_the_enabled_algorithms(): void {
		self::hash_mode(
			array(
				'sri_sha384' => 1,
				'sri_sha512' => 1,
			)
		);
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringContainsString( 'integrity="sha256-' . self::SHA256 . ' sha384-' . self::SHA384 . '" crossorigin="anonymous"', $tag, 'No sha512 stored' );
		$this->assertStringContainsString( "'sha256-" . self::SHA256 . "' 'sha384-" . self::SHA384 . "'", $this->csp );

		self::hash_mode( array( 'sri_sha256' => 0 ) );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringContainsString( 'integrity="sha384-' . self::SHA384 . '"', $tag );
		preg_match( '/script-src [^;]*/', $this->csp, $script_src );
		$this->assertStringNotContainsString( "'sha256-", $script_src[0] );
	}

	public function test_crossorigin_already_in_the_page_is_kept(): void {
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js" crossorigin="use-credentials"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringContainsString( 'crossorigin="use-credentials"', $tag );
		$this->assertStringNotContainsString( 'anonymous', $tag );
	}

	public function test_no_integrity_without_stored_hashes(): void {
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js', false );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringNotContainsString( 'integrity', $tag, 'Until 1.3.x: integrity=""' );
		$this->assertStringNotContainsString( 'crossorigin', $tag );
		$this->assertMatchesRegularExpression( '/ nonce="[0-9a-f]+"/', $tag, 'Still whitelisted' );

		self::hash_mode();
		$this->page( '<script src="https://cdn.example.com/x.js"></script><script src="https://cdn.example.com/x.js"></script>' );
		$this->assertStringNotContainsString( "''", $this->csp );
	}

	public function test_no_hashes_in_the_policy_without_the_integrity_attribute(): void {
		self::hash_mode( array( 'sri_script' => 0 ) );
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringNotContainsString( 'integrity', $tag );
		$this->assertStringNotContainsString( self::SHA256, $this->csp, 'A hash allows an external script only with integrity' );

		self::hash_mode();
		self::external( 'script-src', 'script', 'https://fonts.googleapis.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://fonts.googleapis.com/x.js"></script>' ), 'https://fonts.googleapis.com/x.js' );
		$this->assertStringNotContainsString( 'integrity', $tag, 'API that does not support SRI' );
		$this->assertStringNotContainsString( self::SHA256, $this->csp );
	}

	/**
	 * The same URL with a row of the reports (v-capt, without hashes) and a row of the pages.
	 *
	 * @return array<string, array{bool}>
	 */
	public function report_row_first(): array {
		return array(
			'report row read first' => array( true ),
			'page row read first'   => array( false ),
		);
	}

	/**
	 * The row of the page, with its hashes, is used whatever the order of the rows.
	 *
	 * @dataProvider report_row_first
	 * @param bool $report_first True to insert the v-capt row first.
	 * @return void
	 */
	public function test_the_row_of_the_page_is_preferred_to_the_report_row( bool $report_first ): void {
		self::hash_mode();
		if ( $report_first ) {
			self::external( 'script-src', 'v-capt', 'https://cdn.example.com/x.js', false );
			self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		} else {
			self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
			self::external( 'script-src', 'v-capt', 'https://cdn.example.com/x.js', false );
		}
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringContainsString( 'integrity="sha256-' . self::SHA256 . '"', $tag );
		$this->assertStringContainsString( "'sha256-" . self::SHA256 . "'", $this->csp );
	}

	public function test_a_row_with_hashes_is_preferred(): void {
		self::hash_mode();
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js', false );
		self::external( 'script-src', 'script', 'https://cdn.example.com/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/x.js"></script>' ), 'https://cdn.example.com/x.js' );
		$this->assertStringContainsString( 'integrity="sha256-' . self::SHA256 . '"', $tag );
	}

	/**
	 * Addresses and entries of the sources that do not support SRI.
	 *
	 * @return array<string, array{string, array<string>, bool}>
	 */
	public function not_sri_sources(): array {
		$defaults = array( 'fonts.googleapis', 'consent.cookiebot.com', 'cookie-cdn.cookiepro.com' );
		return array(
			'google fonts'               => array( 'https://fonts.googleapis.com/css?family=Roboto', $defaults, true ),
			'google fonts, other TLD'    => array( 'https://fonts.googleapis.cn/css', $defaults, true ),
			'protocol-relative'          => array( '//fonts.googleapis.com/css', $defaults, true ),
			'capital letters'            => array( 'https://FONTS.GOOGLEAPIS.COM/css', $defaults, true ),
			'host with a final dot'      => array( 'https://consent.cookiebot.com./uc.js', $defaults, true ),
			'only in the query'          => array( 'https://cdn.example.com/x.js?ref=fonts.googleapis', $defaults, false ),
			'only in the path'           => array( 'https://example.com/wp-content/plugins/consent.cookiebot.com-helper/a.js', $defaults, false ),
			'not at a dot'               => array( 'https://myfonts.googleapis.com/css', $defaults, false ),
			'other subdomain'            => array( 'https://cdn.cookiebot.com/x.js', $defaults, false ),
			'relative address'           => array( '/wp-content/fonts.googleapis/x.css', $defaults, false ),
			'entry with a path'          => array( 'https://example.com/static/a.js', array( 'example.com/static/' ), true ),
			'entry with a path, no'      => array( 'https://example.com/other/a.js', array( 'example.com/static/' ), false ),
			'entry with a scheme'        => array( 'https://cdn.example.org/a.js', array( 'https://cdn.example.org' ), true ),
			'empty and non-string entry' => array( 'https://cdn.example.org/a.js', array( '', ' ', 5 ), false ),
		);
	}

	/**
	 * The default list (since 1.4.0).
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function default_not_sri_sources(): array {
		return array(
			'gtag.js'               => array( 'https://www.googletagmanager.com/gtag/js?id=G-XXXX', true ),
			'analytics.js'          => array( 'https://www.google-analytics.com/analytics.js', true ),
			'reCAPTCHA'             => array( 'https://www.google.com/recaptcha/api.js?render=x', true ),
			'reCAPTCHA, recaptcha.net' => array( 'https://www.recaptcha.net/recaptcha/api.js', true ),
			'other path of google'  => array( 'https://www.google.com/other/x.js', false ),
			'Maps'                  => array( 'https://maps.googleapis.com/maps/api/js?key=k', true ),
			'Stripe'                => array( 'https://js.stripe.com/v3/', true ),
			'PayPal SDK'            => array( 'https://www.paypal.com/sdk/js?client-id=x', true ),
			'other path of paypal'  => array( 'https://www.paypal.com/other.js', false ),
			'Font Awesome Kit'      => array( 'https://kit.fontawesome.com/abc123.js', true ),
			'Font Awesome CDN'      => array( 'https://use.fontawesome.com/releases/v5.15.4/css/all.css', false ),
			'Adobe Fonts'           => array( 'https://use.typekit.net/abc1def.css', true ),
			'Google Fonts'          => array( 'https://fonts.googleapis.com/css2?family=Roboto', true ),
			'other script'          => array( 'https://cdn.jsdelivr.net/npm/x@1/x.js', false ),
		);
	}

	/**
	 * The default list gives no integrity to these services.
	 *
	 * @dataProvider default_not_sri_sources
	 * @param string $url      The address.
	 * @param bool   $excluded Whether it gets no integrity.
	 * @return void
	 */
	public function test_default_not_sri_sources( string $url, bool $excluded ): void {
		self::hash_mode();
		self::external( 'script-src', 'script', $url );
		$tag = self::script_tag( $this->page( '<script src="' . esc_attr( $url ) . '"></script>' ), $url );
		$this->assertNotSame( '', $tag );
		$this->assertSame( ! $excluded, false !== strpos( $tag, 'integrity=' ), $tag );
	}

	/**
	 * The entries are compared with the host (and, with "/", with the host and the path).
	 *
	 * @dataProvider not_sri_sources
	 * @param string        $url      The address.
	 * @param array<string> $sources  The entries.
	 * @param bool          $expected Whether it does not support SRI.
	 * @return void
	 */
	public function test_is_not_sri_source( string $url, array $sources, bool $expected ): void {
		$this->assertSame( $expected, \NUNIL\Nunil_Lib_Utils::is_not_sri_source( $url, $sources ) );
	}

	public function test_an_address_that_contains_a_not_sri_source_only_in_the_query_gets_the_integrity(): void {
		self::hash_mode();
		$src = 'https://cdn.example.com/x.js?ref=fonts.googleapis';
		self::external( 'script-src', 'script', $src );
		$tag = self::script_tag( $this->page( '<script src="' . esc_attr( $src ) . '"></script>' ), $src );
		$this->assertStringContainsString( 'integrity="sha256-' . self::SHA256 . '"', $tag );
		$this->assertStringContainsString( "'sha256-" . self::SHA256 . "'", $this->csp );
	}

	public function test_the_filter_can_add_a_source_with_a_path(): void {
		self::hash_mode();
		add_filter(
			'no_unsafe_inline_not_sri_sources',
			function ( $sources ) {
				$sources[] = 'cdn.example.com/dynamic/';
				return $sources;
			}
		);
		self::external( 'script-src', 'script', 'https://cdn.example.com/dynamic/x.js' );
		$tag = self::script_tag( $this->page( '<script src="https://cdn.example.com/dynamic/x.js"></script>' ), 'https://cdn.example.com/dynamic/x.js' );
		remove_all_filters( 'no_unsafe_inline_not_sri_sources' );
		$this->assertStringNotContainsString( 'integrity', $tag );
		$this->assertStringNotContainsString( self::SHA256, $this->csp );
	}
}
