<?php declare(strict_types=1);
/**
 * Attributes reserved to no-unsafe-inline-fix-style.js injected in the page (1.4.0).
 *
 * The script applies data-nunil-style, data-style-nunil-*, data-nunil-css and
 * data-nunil-blob-css through the CSSOM, also on elements already in the page: injected in the
 * HTML of the page they became inline styles not allowed by style-src (found with the injection
 * lab of phase 6). The plugin removes them.
 */
final class Nunil_Reserved_AttributesTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private static function manipulated( string $body ): string {
		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>t</title></head><body>' . $body . '</body></html>';
		$dom  = new \NUNIL\Nunil_Manipulate_DOM();
		if ( 'MASTERMINDS' === \NUNIL\Nunil_Capture::detect_method() ) {
			$html5 = new ReflectionProperty( \NUNIL\Nunil_Capture::class, 'html5' );
			nunil_test_accessible( $html5 );
			$html5->setValue(
				$dom,
				new \Masterminds\HTML5(
					array(
						'encode_entities' => false,
						'disable_html_ns' => true,
					)
				)
			);
		}
		$dom->load_html( $html );
		$dom->get_local_csp();
		return strval( $dom->get_manipulated() );
	}

	public function test_reserved_attributes_are_removed(): void {
		$output = self::manipulated(
			'<p data-nunil-style="outline:4px solid red">a</p>'
			. '<p data-style-nunil-w="outline:4px solid red" data-style-nunil-inh="x">b</p>'
			. '<style data-nunil-css="1"></style><style data-nunil-blob-css="p{color:red}"></style>'
			. '<template><p data-nunil-style="color:red">c</p></template>'
		);

		$this->assertDoesNotMatchRegularExpression( '/data-nunil-style|data-style-nunil-|data-nunil-css|data-nunil-blob-css/', $output );
		$this->assertStringContainsString( '>a</p>', $output );
	}

	public function test_other_attributes_of_the_plugin_are_kept(): void {
		$output = self::manipulated( '<p data-style="a" data-nunil-styles="b" data-nunil-copy="1">a</p>' );

		$this->assertStringContainsString( 'data-style="a"', $output );
		$this->assertStringContainsString( 'data-nunil-styles="b"', $output );
		$this->assertStringContainsString( 'data-nunil-copy="1"', $output );
	}
}
