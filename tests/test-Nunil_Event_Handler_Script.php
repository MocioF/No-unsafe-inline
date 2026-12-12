<?php declare(strict_types=1);
/**
 * Script injected in place of the event handlers (Nunil_Manipulate_DOM::evh_allow_wl_hash).
 */
final class Nunil_Event_Handler_ScriptTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Moves the onclick handler of a <button> and returns the injected script.
	 *
	 * @param string $id      The id of the button ('' for none).
	 * @param string $onclick The handler.
	 * @return string
	 */
	private function injected_script( string $id, string $onclick ): string {
		$dom  = new \NUNIL\Nunil_Manipulate_DOM();
		$doc  = new \DOMDocument();
		$node = $doc->createElement( 'button' );
		if ( '' !== $id ) {
			$node->setAttribute( 'id', $id );
		}
		$node->setAttribute( 'onclick', $onclick );

		$method = new ReflectionMethod( $dom, 'evh_allow_wl_hash' );
		$method->setAccessible( true );
		$method->invokeArgs( $dom, array( &$node, 'onclick' ) );
		$this->assertFalse( $node->hasAttribute( 'onclick' ) );

		$property = new ReflectionProperty( $dom, 'injected_inline_script' );
		$property->setAccessible( true );
		return (string) $property->getValue( $dom );
	}

	public function test_plain_id(): void {
		$script = $this->injected_script( 'btn-1', 'go();' );
		$this->assertStringContainsString( 'document.getElementById("btn-1").addEventListener("click", function() {', $script );
		$this->assertStringContainsString( 'go();', $script );
	}

	public function test_id_is_a_javascript_string_literal(): void {
		$script = $this->injected_script( 'a"b\\c</script>', 'go();' );
		$this->assertStringContainsString( 'getElementById("a\\u0022b\\\\c\\u003C\\/script\\u003E")', $script );
	}

	public function test_handler_cannot_close_the_script_element(): void {
		$script = $this->injected_script( 'btn-1', 'document.write("</SCRIPT><script>x()</script><!-- y")' );
		$this->assertDoesNotMatchRegularExpression( '#</script#i', $script );
		$this->assertStringNotContainsString( '<!--', $script );
		$this->assertStringContainsString( 'document.write("<\\/SCRIPT><script>x()<\\/script><\\!-- y")', $script );
	}

	public function test_id_is_added_when_missing(): void {
		$script = $this->injected_script( '', 'go();' );
		$this->assertMatchesRegularExpression( '/getElementById\("nunil-[0-9a-f]{64}"\)/', $script );
	}
}
