<?php declare(strict_types=1);
/**
 * Hash used to look up and allow inline contents, in every inline_scripts_mode.
 *
 * Since 1.4.0 only the hash of the algorithm in use is calculated in the manipulation:
 * the CSP sources and the whitelist lookups have to be the same in every mode.
 */
final class Nunil_Manipulate_DOM_Hash_ModesTest extends \WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
	}

	public function set_up(): void {
		global $nunil_fibers;
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		Nunil_Bench_Runner::delete_models();
		$nunil_fibers = array();
	}

	public function tear_down(): void {
		global $nunil_fibers;
		$nunil_fibers = array();
		remove_action( 'shutdown', array( \Rubix\ML\Classifiers\Nunil_Knn_Trainer::class, 'save_pending_models' ), PHP_INT_MAX );
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Modes and the algorithm they use.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_hash_modes(): array {
		return array(
			'sha256' => array( 'sha256' ),
			'sha384' => array( 'sha384' ),
			'sha512' => array( 'sha512' ),
		);
	}

	/**
	 * A whitelisted script of the database and an inline style attribute whitelisted by hash.
	 *
	 * @return array{script: string, style: string}
	 */
	private static function whitelisted_contents(): array {
		$rows = Nunil_Bench_Fixtures::db_rows( 300 );
		foreach ( $rows['inline'] as $row ) {
			if ( 'script' === $row['tagname'] && 1 === $row['whitelist'] ) {
				return array(
					'script' => $row['script'],
					'style'  => 'display:none',
				);
			}
		}
		throw new \RuntimeException( 'No whitelisted script in the fixtures.' );
	}

	/**
	 * Manipulates a page with the given mode.
	 *
	 * @param string $mode The inline_scripts_mode.
	 * @param string $body The body.
	 * @return array{csp: array<array{directive: string, source: string}>, html: string}
	 */
	private function manipulate( string $mode, string $body ): array {
		$options                        = (array) get_option( 'no-unsafe-inline' );
		$options['inline_scripts_mode'] = $mode;
		update_option( 'no-unsafe-inline', $options );

		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body>' . $body . '</body></html>' );
		$csp  = $dom->get_local_csp();
		$html = (string) $dom->get_manipulated();
		return array(
			'csp'  => $csp,
			'html' => $html,
		);
	}

	/**
	 * Sources of a directive.
	 *
	 * @param array<array{directive: string, source: string}> $csp       The local whitelist.
	 * @param string                                          $directive The directive.
	 * @return array<string>
	 */
	private static function sources( array $csp, string $directive ): array {
		$sources = array();
		foreach ( $csp as $entry ) {
			if ( $directive === $entry['directive'] ) {
				$sources[] = $entry['source'];
			}
		}
		return $sources;
	}

	/**
	 * @dataProvider provide_hash_modes
	 */
	public function test_whitelisted_script_is_allowed_with_the_hash_of_the_mode( string $algo ): void {
		$contents = self::whitelisted_contents();
		$run      = $this->manipulate( $algo, '<script>' . $contents['script'] . '</script><script>alert(1)</script>' );

		$expected = $algo . '-' . \NUNIL\Nunil_Capture::calculate_hash( $algo, $contents['script'], true );
		$sources  = self::sources( $run['csp'], 'script-src' );
		$this->assertContains( $expected, $sources );
		$this->assertNotContains( $algo . '-' . \NUNIL\Nunil_Capture::calculate_hash( $algo, 'alert(1)', true ), $sources );
		$this->assertStringNotContainsString( 'nonce=', $run['html'] );
		foreach ( $sources as $source ) {
			$this->assertDoesNotMatchRegularExpression( '/^sha(256|384|512)-$/', $source, 'No source with an empty hash' );
		}
	}

	/**
	 * @dataProvider provide_hash_modes
	 */
	public function test_style_attribute_and_injected_elements_use_the_hash_of_the_mode( string $algo ): void {
		$contents = self::whitelisted_contents();
		$run      = $this->manipulate( $algo, '<div style="' . $contents['style'] . '">x</div>' );

		$this->assertStringNotContainsString( 'style="', $run['html'] );
		$styles = self::sources( $run['csp'], 'style-src' );
		// Since 1.4.0 also the hash of the empty <style> (fix_setattribute_style, enabled by default).
		$empty  = $algo . '-' . base64_encode( hash( $algo, '', true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a CSP hash.
		$this->assertContains( $empty, $styles );
		$this->assertCount( 1, preg_grep( '/^' . $algo . '-.+$/', array_diff( $styles, array( $empty ) ) ), 'The injected stylesheet is allowed by its hash' );
	}

	public function test_nonce_mode_looks_up_with_sha256(): void {
		$contents = self::whitelisted_contents();
		$run      = $this->manipulate( 'nonce', '<script>' . $contents['script'] . '</script><script>alert(1)</script>' );

		$this->assertSame( 1, substr_count( $run['html'], '<script nonce=' ) );
		$this->assertSame( array(), preg_grep( '/^sha/', self::sources( $run['csp'], 'script-src' ) ) );
	}
}
