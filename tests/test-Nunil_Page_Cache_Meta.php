<?php declare(strict_types=1);
/**
 * Page caches without nonces: the policy is also put in the page with <meta http-equiv>.
 */
final class Nunil_Page_Cache_MetaTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'active_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php' ) );
		$this->set_options( 'no-unsafe-inline-tools', array( 'enable_protection' => 1 ) );
		$GLOBALS['nunil_csp_meta'] = '';
	}

	public function tear_down(): void {
		remove_all_filters( 'no_unsafe_inline_page_caches' );
		remove_all_filters( 'no_unsafe_inline_csp_meta_for_page_cache' );
		$GLOBALS['nunil_csp_meta'] = '';
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Sets some options of the plugin.
	 *
	 * @param string               $option  The option.
	 * @param array<string, mixed> $changes The values to change.
	 * @return void
	 */
	private function set_options( string $option, array $changes ): void {
		update_option( $option, array_merge( (array) get_option( $option ), $changes ) );
	}

	/**
	 * Options with hashes everywhere.
	 *
	 * @return void
	 */
	private function use_hashes(): void {
		$this->set_options(
			'no-unsafe-inline',
			array(
				'inline_scripts_mode' => 'sha256',
				'script-src_mode'     => 'hash',
				'style-src_mode'      => 'hash',
				'sri_script'          => 1,
				'sri_sha256'          => 1,
			)
		);
	}

	/**
	 * A page through the pipeline of the plugin: manipulation, policy and <meta> injector.
	 *
	 * @return string The page sent.
	 */
	private function page(): string {
		$public = new \NUNIL\publc\No_Unsafe_Inline_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$html   = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>T</title><style>body{color:red}</style></head><body><script>var a = 1;</script></body></html>';
		$output = $public->filter_final_output( $html );
		$public->output_csp_headers( $output );
		return $public->filter_manipulated( $output );
	}

	/**
	 * The content of the <meta> with the policy, null if there is none.
	 *
	 * @param string $page The page.
	 * @return string|null
	 */
	private function meta_policy( string $page ): ?string {
		if ( 1 !== preg_match( '/<meta http-equiv="Content-Security-Policy" content="([^"]*)">/', $page, $m ) ) {
			return null;
		}
		return html_entity_decode( $m[1], ENT_QUOTES );
	}

	public function test_needs_meta(): void {
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'No cache, nonces' );

		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'Cache with nonces: a cached nonce is the same for everybody' );

		$this->use_hashes();
		$this->assertTrue( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'Cache with hashes' );

		update_option( 'active_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php' ) );
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'Hashes without cache' );
	}

	public function test_the_filter_decides_but_never_with_nonces(): void {
		add_filter( 'no_unsafe_inline_csp_meta_for_page_cache', '__return_true' );
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'Never with nonces' );
		$this->use_hashes();
		$this->assertTrue( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'Forced without a cache found' );

		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		remove_all_filters( 'no_unsafe_inline_csp_meta_for_page_cache' );
		add_filter( 'no_unsafe_inline_csp_meta_for_page_cache', '__return_false' );
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::needs_meta( (array) get_option( 'no-unsafe-inline' ) ), 'A cache that keeps the headers' );
	}

	public function test_the_cached_page_carries_its_policy(): void {
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$this->use_hashes();
		$this->set_options( 'no-unsafe-inline', array( 'frame-ancestors_enabled' => 1 ) );
		global $wpdb;
		\NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'style-src', 'style', 'body{color:red}', false, true );
		\NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', 'var a = 1;', false, true );
		$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'nunil_inline_scripts SET whitelist = 1' ); // phpcs:ignore WordPress.DB

		$page   = $this->page();
		$policy = $this->meta_policy( $page );
		$this->assertNotNull( $policy );
		$this->assertMatchesRegularExpression( '/<head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy"/', $page, 'Right after <meta charset>, before the contents it protects' );

		$hash_style  = base64_encode( hash( 'sha256', 'body{color:red}', true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$hash_script = base64_encode( hash( 'sha256', 'var a = 1;', true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringContainsString( "'sha256-" . $hash_style . "'", $policy );
		$this->assertStringContainsString( "'sha256-" . $hash_script . "'", $policy );
		$this->assertStringNotContainsString( 'nonce-', $policy );
		foreach ( array( 'frame-ancestors', 'report-uri', 'report-to', 'sandbox', 'Content-Security-Policy:' ) as $not_in_meta ) {
			$this->assertStringNotContainsString( $not_in_meta, $policy );
		}
	}

	public function test_no_meta_with_nonces_without_cache_or_report_only(): void {
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$this->assertNull( $this->meta_policy( $this->page() ), 'Nonces' );

		$this->use_hashes();
		update_option( 'active_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php' ) );
		$GLOBALS['nunil_csp_meta'] = '';
		$this->assertNull( $this->meta_policy( $this->page() ), 'No cache' );

		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$this->set_options( 'no-unsafe-inline-tools', array( 'test_policy' => 1 ) );
		$GLOBALS['nunil_csp_meta'] = '';
		$this->assertNull( $this->meta_policy( $this->page() ), 'Report-only' );
	}

	public function test_csp_meta_from_header(): void {
		$meta = \NUNIL\publc\No_Unsafe_Inline_Public::csp_meta_from_header( "Content-Security-Policy: default-src 'self'; frame-ancestors 'self'; script-src 'sha256-a+b/c='; report-uri https://example.org/r; report-to g;" );
		$this->assertSame( '<meta http-equiv="Content-Security-Policy" content="default-src &#039;self&#039;;  script-src &#039;sha256-a+b/c=&#039;;">', $meta );
	}
}
