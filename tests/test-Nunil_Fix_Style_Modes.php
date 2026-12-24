<?php declare(strict_types=1);
/**
 * Modes of the policy on the <script> of no-unsafe-inline-fix-style.js.
 */
final class Nunil_Fix_Style_ModesTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	public function test_modes_from_the_options(): void {
		$this->assertSame(
			' data-nunil-inline="sha384" data-nunil-style-src="hash" data-nunil-script-src="nonce" data-nunil-write-nonce="1"',
			\NUNIL\includes\No_Unsafe_Inline::fix_style_modes(
				array(
					'inline_scripts_mode' => 'sha384',
					'style-src_mode'      => 'hash',
					'script-src_mode'      => 'nonce',
					'nonce_document_write' => 1,
				)
			)
		);
		$this->assertSame(
			' data-nunil-inline="nonce" data-nunil-style-src="nonce" data-nunil-script-src="nonce" data-nunil-write-nonce="0"',
			\NUNIL\includes\No_Unsafe_Inline::fix_style_modes( array() ),
			'Nonces are the defaults'
		);
	}

	public function test_attributes_only_on_the_script_of_the_plugin(): void {
		$tag = "<script src=\"https://example.org/fix-style.js?ver=1\" id=\"x-js\"></script>\n";
		$this->assertStringStartsWith(
			'<script data-nunil-inline="nonce" data-nunil-style-src="nonce" data-nunil-script-src="nonce" data-nunil-write-nonce="0" src=',
			\NUNIL\includes\No_Unsafe_Inline::add_fix_style_modes( $tag, 'no-unsafe-inline_fix_setattribute_style' )
		);
		$this->assertStringStartsWith( '<script data-nunil-inline=', \NUNIL\includes\No_Unsafe_Inline::add_fix_style_modes( $tag, 'no-unsafe-inline_strict_dynamic' ) );
		$this->assertSame( $tag, \NUNIL\includes\No_Unsafe_Inline::add_fix_style_modes( $tag, 'jquery-core' ) );
	}

	public function test_printed_by_wordpress(): void {
		$options                           = (array) get_option( 'no-unsafe-inline' );
		$options['fix_setattribute_style'] = 1;
		$options['inline_scripts_mode']    = 'sha256';
		update_option( 'no-unsafe-inline', $options );
		$tools                      = (array) get_option( 'no-unsafe-inline-tools' );
		$tools['enable_protection'] = 1;
		update_option( 'no-unsafe-inline-tools', $tools );

		$GLOBALS['wp_scripts'] = new \WP_Scripts();
		( new \NUNIL\includes\No_Unsafe_Inline() )->enqueue_common_scripts();
		ob_start();
		wp_print_scripts( 'no-unsafe-inline_fix_setattribute_style' );
		$html = (string) ob_get_clean();
		remove_filter( 'script_loader_tag', array( \NUNIL\includes\No_Unsafe_Inline::class, 'add_fix_style_modes' ) );

		// WordPress < 6.4 prints its attributes with single quotes (src='...').
		$this->assertMatchesRegularExpression( '/<script data-nunil-inline="sha256" data-nunil-style-src="[a-z]+" data-nunil-script-src="[a-z]+"[^>]* src=["\'][^"\']*no-unsafe-inline-fix-style/', $html );
	}

	/**
	 * The queued scripts of the plugin, in order, with these options.
	 *
	 * @param array<string, mixed> $options Options of the plugin.
	 * @return array<int, string>
	 */
	private function queue( array $options ): array {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), $options ) );
		$tools                      = (array) get_option( 'no-unsafe-inline-tools' );
		$tools['enable_protection'] = 1;
		update_option( 'no-unsafe-inline-tools', $tools );
		$GLOBALS['wp_scripts'] = new \WP_Scripts();
		wp_enqueue_script( 'other', 'https://example.org/other.js', array(), '1', false );
		( new \NUNIL\includes\No_Unsafe_Inline() )->enqueue_common_scripts();
		remove_filter( 'script_loader_tag', array( \NUNIL\includes\No_Unsafe_Inline::class, 'add_fix_style_modes' ) );
		return array_values( $GLOBALS['wp_scripts']->queue );
	}

	public function test_the_emulation_of_strict_dynamic_after_fix_style(): void {
		$queue = $this->queue(
			array(
				'fix_setattribute_style' => 1,
				'use_strict-dynamic'     => 1,
				'emulate_strict-dynamic' => 1,
				'script-src_mode'        => 'nonce',
			)
		);
		$this->assertSame( array( 'no-unsafe-inline_fix_setattribute_style', 'no-unsafe-inline_strict_dynamic' ), array_slice( $queue, 0, 2 ) );
	}

	public function test_the_emulation_without_fix_style(): void {
		$queue = $this->queue(
			array(
				'fix_setattribute_style' => 0,
				'use_strict-dynamic'     => 1,
				'emulate_strict-dynamic' => 1,
				'script-src_mode'        => 'nonce',
			)
		);
		$this->assertSame( 'no-unsafe-inline_strict_dynamic', $queue[0] );
	}

	/**
	 * Options without the emulation.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public function without_emulation(): array {
		return array(
			'option off'          => array( array( 'emulate_strict-dynamic' => 0 ) ),
			'no strict-dynamic'   => array( array( 'use_strict-dynamic' => 0 ) ),
			'no nonces'           => array(
				array(
					'script-src_mode'     => 'hash',
					'inline_scripts_mode' => 'sha256',
				),
			),
		);
	}

	/**
	 * The emulation is not loaded.
	 *
	 * @dataProvider without_emulation
	 * @param array<string, mixed> $changes Options.
	 * @return void
	 */
	public function test_the_emulation_is_not_loaded( array $changes ): void {
		$queue = $this->queue(
			array_merge(
				array(
					'fix_setattribute_style' => 1,
					'use_strict-dynamic'     => 1,
					'emulate_strict-dynamic' => 1,
					'script-src_mode'        => 'nonce',
					'inline_scripts_mode'    => 'nonce',
				),
				$changes
			)
		);
		$this->assertNotContains( 'no-unsafe-inline_strict_dynamic', $queue );
	}
}
