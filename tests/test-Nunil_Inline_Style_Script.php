<?php declare(strict_types=1);
/**
 * Style attributes moved to the injected stylesheet and applied with CSSOM by the injected
 * script (Nunil_Manipulate_DOM::ils_allow_wl_hash() and ils_script(), 1.4.0).
 *
 * The behaviour in a browser is checked by tests/browser (make browser-test).
 */
final class Nunil_Inline_Style_ScriptTest extends \WP_UnitTestCase {

	/**
	 * The object under test.
	 *
	 * @var \NUNIL\Nunil_Manipulate_DOM
	 */
	private $dom;

	/**
	 * Document of the elements.
	 *
	 * @var \DOMDocument
	 */
	private $doc;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$this->dom = new \NUNIL\Nunil_Manipulate_DOM();
		$this->doc = new \DOMDocument();
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Creates an element and moves its style attribute.
	 *
	 * @param array<string, string> $attributes The attributes.
	 * @return \DOMElement
	 */
	private function element( array $attributes ): \DOMElement {
		$node = $this->doc->createElement( 'p' );
		foreach ( $attributes as $name => $value ) {
			$node->setAttribute( $name, $value );
		}
		$method = new ReflectionMethod( $this->dom, 'ils_allow_wl_hash' );
		nunil_test_accessible( $method );
		$method->invokeArgs( $this->dom, array( &$node ) );
		$this->assertFalse( $node->hasAttribute( 'style' ) );
		return $node;
	}

	/**
	 * A private member of the object under test.
	 *
	 * @param string $name Property, or method to call.
	 * @return mixed
	 */
	private function get( string $name ) {
		if ( method_exists( $this->dom, $name ) ) {
			$method = new ReflectionMethod( $this->dom, $name );
			nunil_test_accessible( $method );
			return $method->invoke( $this->dom );
		}
		$property = new ReflectionProperty( $this->dom, $name );
		nunil_test_accessible( $property );
		return $property->getValue( $this->dom );
	}

	public function test_no_styles_no_script(): void {
		$this->assertSame( '', $this->get( 'ils_script' ) );
	}

	public function test_class_attribute_and_rule(): void {
		$node  = $this->element( array( 'style' => 'color: red' ) );
		$token = $node->getAttribute( 'data-nunil-ils' );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}-0$/', $token );
		$this->assertSame( 'nunil-fly-' . $token, $node->getAttribute( 'class' ) );
		$this->assertSame( '[data-nunil-ils="' . $token . '"].nunil-fly-' . $token . '{color: red; }' . PHP_EOL, $this->get( 'injected_inline_style' ) );
	}

	public function test_own_class_kept(): void {
		$node = $this->element(
			array(
				'class' => ' a b ',
				'style' => 'color: red;',
			)
		);
		$this->assertSame( 'a b nunil-fly-' . $node->getAttribute( 'data-nunil-ils' ), $node->getAttribute( 'class' ) );
	}

	public function test_same_style_one_token(): void {
		$a = $this->element( array( 'style' => 'color: red' ) );
		$b = $this->element( array( 'style' => 'color: red;' ) );
		$c = $this->element( array( 'style' => 'color: blue' ) );
		$this->assertSame( $a->getAttribute( 'data-nunil-ils' ), $b->getAttribute( 'data-nunil-ils' ) );
		$this->assertNotSame( $a->getAttribute( 'data-nunil-ils' ), $c->getAttribute( 'data-nunil-ils' ) );
		$this->assertSame( 2, substr_count( (string) $this->get( 'injected_inline_style' ), '{' ) );
		$this->assertCount( 2, $this->get( 'ils_styles' ) );
	}

	public function test_token_already_in_the_markup_replaced(): void {
		$node = $this->element(
			array(
				'data-nunil-ils' => 'fake-0',
				'style'          => 'color: red',
			)
		);
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}-0$/', $node->getAttribute( 'data-nunil-ils' ) );
	}

	public function test_style_cannot_close_the_injected_elements(): void {
		$this->element( array( 'style' => "font-family: 'a</style><b>x</b></script><!--'" ) );
		$css = (string) $this->get( 'injected_inline_style' );
		$this->assertStringNotContainsString( '</', $css );
		$this->assertStringContainsString( "font-family: 'a<\\/style><b>x<\\/b><\\/script><!--';", $css );

		$script = (string) $this->get( 'ils_script' );
		$this->assertDoesNotMatchRegularExpression( '#</|<!--#', $script );
		$this->assertStringContainsString( '\\u003C/style\\u003E', $script );
	}

	public function test_script(): void {
		$node   = $this->element( array( 'style' => 'display: none' ) );
		$token  = $node->getAttribute( 'data-nunil-ils' );
		$script = (string) $this->get( 'ils_script' );
		$this->assertStringStartsWith( "(function (S) {\n", $script );
		$this->assertStringContainsString( "el.style.cssText = S[t] + el.style.cssText;\n", $script );
		$this->assertStringEndsWith( "})({\n\"" . $token . "\": \"display: none;\"\n});\n", $script );
	}

	public function test_injected_elements(): void {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body><p style="color: red">x</p></body></html>' );
		$this->dom = $dom;

		$node   = $dom->domdocument->getElementsByTagName( 'p' )->item( 0 );
		$method = new ReflectionMethod( $dom, 'ils_allow_wl_hash' );
		nunil_test_accessible( $method );
		$method->invokeArgs( $dom, array( &$node ) );
		$inject = new ReflectionMethod( $dom, 'inject_inline_style' );
		nunil_test_accessible( $inject );
		$inject->invoke( $dom );

		$head  = $dom->domdocument->getElementsByTagName( 'head' )->item( 0 );
		$style = nunil_test_element_child( $head, true );
		$this->assertSame( 'nunil-internal-stylesheet', $style->getAttribute( 'id' ) );

		$body   = $dom->domdocument->getElementsByTagName( 'body' )->item( 0 );
		$script = nunil_test_element_child( $body, true );
		$this->assertSame( 'script', strtolower( $script->nodeName ) );
		$this->assertStringStartsWith( '(function (S) {', $script->textContent );
		$this->assertSame( $style->getAttribute( 'nonce' ), $script->getAttribute( 'nonce' ) );
	}
}
