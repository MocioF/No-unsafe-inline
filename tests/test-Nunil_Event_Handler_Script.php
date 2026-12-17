<?php declare(strict_types=1);
/**
 * Event handlers moved from the attributes to the injected script
 * (Nunil_Manipulate_DOM::evh_allow_wl_hash() and evh_script(), 1.4.0).
 *
 * The behaviour in a browser is checked by tests/browser (make browser-test).
 */
final class Nunil_Event_Handler_ScriptTest extends \WP_UnitTestCase {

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
		remove_all_filters( 'no_unsafe_inline_generate_nonce' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Creates an element and moves its event handler attributes.
	 *
	 * @param string                $tag        The tag name.
	 * @param array<string, string> $attributes The attributes.
	 * @return \DOMElement
	 */
	private function element( string $tag, array $attributes ): \DOMElement {
		$node = $this->doc->createElement( $tag );
		foreach ( $attributes as $name => $value ) {
			$node->setAttribute( $name, $value );
		}
		$method = new ReflectionMethod( $this->dom, 'evh_allow_wl_hash' );
		nunil_test_accessible( $method );
		foreach ( array_keys( $attributes ) as $name ) {
			if ( 0 === strpos( $name, 'on' ) ) {
				$method->invokeArgs( $this->dom, array( &$node, $name ) );
				$this->assertFalse( $node->hasAttribute( $name ) );
			}
		}
		return $node;
	}

	/**
	 * The injected script.
	 *
	 * @return string
	 */
	private function script(): string {
		$method = new ReflectionMethod( $this->dom, 'evh_script' );
		nunil_test_accessible( $method );
		return (string) $method->invoke( $this->dom );
	}

	/**
	 * A private property of the object under test.
	 *
	 * @param string $name The property.
	 * @return mixed
	 */
	private function property( string $name ) {
		$property = new ReflectionProperty( $this->dom, $name );
		nunil_test_accessible( $property );
		return $property->getValue( $this->dom );
	}

	public function test_no_handlers_no_script(): void {
		$this->assertSame( '', $this->script() );
	}

	public function test_token_instead_of_id(): void {
		$with_id    = $this->element( 'button', array( 'id' => 'btn-1', 'onclick' => 'go();' ) );
		$without_id = $this->element( 'button', array( 'onclick' => 'stop();' ) );

		$this->assertSame( 'btn-1', $with_id->getAttribute( 'id' ) );
		$this->assertFalse( $without_id->hasAttribute( 'id' ), 'No id is added' );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}-0$/', $with_id->getAttribute( 'data-nunil-evh' ) );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}-1$/', $without_id->getAttribute( 'data-nunil-evh' ) );

		$script = $this->script();
		$this->assertStringContainsString( '"' . $with_id->getAttribute( 'data-nunil-evh' ) . "\": [\"click\", function (__nunil_d, __nunil_f, __nunil_e, __nunil_w) { with (__nunil_d) with (__nunil_f) with (__nunil_e) { return function (event) {\ngo();\n}; } }]", $script );
		$this->assertStringNotContainsString( 'getElementById', $script );
	}

	public function test_same_handler_one_entry(): void {
		$a = $this->element( 'button', array( 'onclick' => 'go();' ) );
		$b = $this->element( 'button', array( 'onclick' => 'go();' ) );
		$c = $this->element( 'a', array( 'onmouseover' => 'go();' ) );

		$this->assertSame( $a->getAttribute( 'data-nunil-evh' ), $b->getAttribute( 'data-nunil-evh' ) );
		$this->assertNotSame( $a->getAttribute( 'data-nunil-evh' ), $c->getAttribute( 'data-nunil-evh' ), 'Another event: another entry' );
		$this->assertSame( 2, substr_count( $this->script(), 'function (__nunil_d' ) );
	}

	public function test_more_handlers_on_one_element(): void {
		$node   = $this->element( 'span', array( 'onclick' => 'a();', 'onMouseOver' => 'b();' ) );
		$tokens = explode( ' ', $node->getAttribute( 'data-nunil-evh' ) );
		$this->assertCount( 2, $tokens );
		$this->assertStringContainsString( '"mouseover", function', $this->script(), 'Event name in lowercase' );
	}

	public function test_tokens_already_in_the_markup_are_dropped(): void {
		$node = $this->element( 'p', array( 'data-nunil-evh' => 'abc-0 xyz-3', 'onclick' => 'go();' ) );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}-0$/', $node->getAttribute( 'data-nunil-evh' ) );
	}

	public function test_token_prefix_is_random_and_safe(): void {
		add_filter(
			'no_unsafe_inline_generate_nonce',
			function () {
				return 'a"b c<d>e-f/g+h=i0123456789abcdef';
			}
		);
		$node = $this->element( 'button', array( 'onclick' => 'go();' ) );
		$this->assertSame( 'abcdefghi0123456-0', $node->getAttribute( 'data-nunil-evh' ) );
	}

	public function test_handler_cannot_close_the_script_element(): void {
		$this->element( 'button', array( 'onclick' => 'document.write("</SCRIPT><script>x()</script><!-- y")' ) );
		$script = $this->script();
		$this->assertDoesNotMatchRegularExpression( '#</script#i', $script );
		$this->assertStringNotContainsString( '<!--', $script );
		$this->assertStringContainsString( 'document.write("<\\/SCRIPT><script>x()<\\/script><\\!-- y")', $script );
	}

	public function test_error_handler_has_the_window_signature(): void {
		$this->element( 'img', array( 'onerror' => 'fix(this);' ) );
		$this->assertStringContainsString( "return __nunil_w ? function (event, source, lineno, colno, error) {\nfix(this);\n} : function (event) {\nfix(this);\n};", $this->script() );
	}

	public function test_handlers_are_created_in_the_global_scope(): void {
		$this->element( 'button', array( 'onclick' => 'go();' ) );
		$script = $this->script();
		$this->assertStringStartsWith( "(function (H) {\n", $script );
		$this->assertMatchesRegularExpression( '/\}\)\(\{\n"[0-9a-f]{16}-0": \["click"/', $script, 'Handlers in the argument of the function' );
	}

	public function test_recorder_only_for_load_and_error_of_elements(): void {
		$this->element( 'body', array( 'onload' => 'a();', 'onerror' => 'b();' ) );
		$this->element( 'button', array( 'onclick' => 'c();' ) );
		$this->assertFalse( $this->property( 'evh_needs_recorder' ) );

		$this->element( 'link', array( 'onload' => 'this.rel="stylesheet"' ) );
		$this->assertTrue( $this->property( 'evh_needs_recorder' ) );
	}

	public function test_injected_scripts(): void {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><meta charset="utf-8"><title>t</title></head><body><img src="a.gif" onload="a()"><button onclick="b()">b</button></body></html>' );
		$this->dom = $dom;
		$this->doc = $dom->domdocument;

		$method = new ReflectionMethod( $dom, 'evh_allow_wl_hash' );
		nunil_test_accessible( $method );
		foreach ( array( 'img' => 'onload', 'button' => 'onclick' ) as $tag => $attribute ) {
			$node = $dom->domdocument->getElementsByTagName( $tag )->item( 0 );
			$method->invokeArgs( $dom, array( &$node, $attribute ) );
		}
		$inject = new ReflectionMethod( $dom, 'inject_inline_script' );
		nunil_test_accessible( $inject );
		$inject->invoke( $dom );

		$head = $dom->domdocument->getElementsByTagName( 'head' )->item( 0 );
		$meta = nunil_test_element_child( $head );
		$this->assertSame( 'meta', strtolower( $meta->nodeName ) );
		$recorder = $meta->nextSibling;
		while ( XML_ELEMENT_NODE !== $recorder->nodeType ) {
			$recorder = $recorder->nextSibling;
		}
		$this->assertSame( 'script', strtolower( $recorder->nodeName ) );
		$this->assertSame( \NUNIL\Nunil_Manipulate_DOM::EVH_RECORDER, $recorder->textContent );

		$body = $dom->domdocument->getElementsByTagName( 'body' )->item( 0 );
		$last = nunil_test_element_child( $body, true );
		$this->assertSame( 'script', strtolower( $last->nodeName ) );
		$this->assertStringStartsWith( '(function (H) {', $last->textContent );
		$this->assertSame( $recorder->getAttribute( 'nonce' ), $last->getAttribute( 'nonce' ) );
	}
}
