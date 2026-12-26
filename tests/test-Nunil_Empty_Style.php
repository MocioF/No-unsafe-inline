<?php declare(strict_types=1);
/**
 * Hash of the empty <style> in style-src: for the styles added by scripts with the inline
 * styles allowed by hash (no-unsafe-inline-fix-style.js inserts them empty and adds their
 * rules through CSSOM; the behaviour in the browser is checked by tests/browser), and
 * whenever the plugin puts a nonce or a hash in style-src.
 */

use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_Empty_StyleTest extends \WP_UnitTestCase {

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
	 * The style-src directive of the policy for a page, with these options.
	 *
	 * @param array<string, mixed> $options Options of the plugin.
	 * @return string
	 */
	private function style_src( array $options ): string {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), $options ) );
		wp_cache_flush();
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$output = $public->filter_final_output( '<!DOCTYPE html><html><head><title>T</title></head><body><p>x</p></body></html>' );
		$public->output_csp_headers( $output );
		preg_match( '/style-src [^;]*/', $this->csp, $m );
		return $m[0] ?? '';
	}

	/**
	 * The hash of the empty string.
	 *
	 * @param string $algo The algorithm.
	 * @return string
	 */
	private static function empty_hash( string $algo ): string {
		return "'" . $algo . '-' . base64_encode( hash( $algo, '', true ) ) . "'"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a CSP hash.
	}

	/**
	 * Inline styles by hash: the algorithm in use.
	 *
	 * @return array<string, array{string}>
	 */
	public function algorithms(): array {
		return array(
			'sha256' => array( 'sha256' ),
			'sha384' => array( 'sha384' ),
			'sha512' => array( 'sha512' ),
		);
	}

	/**
	 * With the inline styles by hash and fix_setattribute_style: the hash of the empty string.
	 *
	 * @dataProvider algorithms
	 * @param string $algo The algorithm.
	 * @return void
	 */
	public function test_the_empty_style_is_allowed_in_hash_mode( string $algo ): void {
		$style_src = $this->style_src(
			array(
				'inline_scripts_mode'    => $algo,
				'fix_setattribute_style' => 1,
			)
		);
		$this->assertStringContainsString( self::empty_hash( $algo ), $style_src );
		$this->assertSame( 1, substr_count( $this->csp, self::empty_hash( $algo ) ), 'Only in style-src' );
	}

	public function test_in_nonce_mode_with_the_nonce(): void {
		$style_src = $this->style_src(
			array(
				'inline_scripts_mode'    => 'nonce',
				'fix_setattribute_style' => 0,
			)
		);
		$this->assertStringContainsString( "'nonce-", $style_src );
		$this->assertStringContainsString( self::empty_hash( 'sha256' ), $style_src, 'The nonce already makes the browsers ignore \'unsafe-inline\'' );
		$this->assertSame( 1, substr_count( $this->csp, self::empty_hash( 'sha256' ) ), 'Only in style-src' );
	}

	public function test_not_when_the_plugin_does_not_manage_style_src(): void {
		$this->style_src(
			array(
				'inline_scripts_mode' => 'nonce',
				'style-src_enabled'   => 0,
			)
		);
		$this->assertStringNotContainsString( self::empty_hash( 'sha256' ), $this->csp );
	}

	public function test_not_without_fix_setattribute_style(): void {
		$style_src = $this->style_src(
			array(
				'inline_scripts_mode'    => 'sha256',
				'fix_setattribute_style' => 0,
			)
		);
		$this->assertStringNotContainsString( self::empty_hash( 'sha256' ), $style_src, 'No nonce or hash in style-src: a base rule with \'unsafe-inline\' would be ignored' );
	}
}
