<?php declare(strict_types=1);
/**
 * Attributes added to external resources (Nunil_Manipulate_DOM::manipulate_external_node).
 */
final class Nunil_External_NodeTest extends \WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		Nunil_Bench_Runner::delete_models();
	}

	public function tear_down(): void {
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Calls manipulate_external_node() on a <script src>.
	 *
	 * @param array<int|false> $index Indexes in external_rows.
	 * @return \DOMElement
	 */
	private function manipulate( array $index ): \DOMElement {
		$dom    = new \NUNIL\Nunil_Manipulate_DOM();
		$doc    = new \DOMDocument();
		$node   = $doc->createElement( 'script' );
		$node->setAttribute( 'src', 'http://example.org/wp-content/plugins/other/not-whitelisted.js' );
		$method = new ReflectionMethod( $dom, 'manipulate_external_node' );
		nunil_test_accessible( $method );
		$method->invokeArgs( $dom, array( &$node, 'script-src', $index ) );
		return $node;
	}

	public function test_not_whitelisted_resource_is_left_unchanged(): void {
		$node = $this->manipulate( array( false ) );
		$this->assertFalse( $node->hasAttribute( 'integrity' ), 'A resource that is not whitelisted must not get the integrity of another resource' );
		$this->assertFalse( $node->hasAttribute( 'crossorigin' ) );
		$this->assertFalse( $node->hasAttribute( 'nonce' ) );
	}

	public function test_whitelisted_resource_gets_integrity_and_nonce(): void {
		$node = $this->manipulate( array( 0 ) );
		$this->assertStringStartsWith( 'sha256-', (string) $node->getAttribute( 'integrity' ) );
		$this->assertSame( 'anonymous', $node->getAttribute( 'crossorigin' ) );
		$this->assertNotSame( '', $node->getAttribute( 'nonce' ) );
	}
}
