<?php declare(strict_types=1);
/**
 * Style attributes, <style> and <script> inside <svg> are found with every HTML parser
 * (1.4.0): with Dom\HTMLDocument (PHP 8.4) SVG elements are in the SVG namespace, and the
 * queries looked only in the HTML namespace (xhtml:…).
 *
 * The icons of the WordPress administration are <svg style="fill: none">.
 */
final class Nunil_Svg_ElementsTest extends \WP_UnitTestCase {

	const PAGE = '<!DOCTYPE html><html><head><title>t</title></head><body>'
		. '<p style="color: red">html</p>'
		. '<svg viewBox="0 0 24 24" style="fill: none"><style>.a { stroke: red; }</style><script>var svgScript = 1;</script><path class="a" d="M0 0L24 24"/></svg>'
		. '<script>var htmlScript = 1;</script>'
		. '</body></html>';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Local names of the nodes of a list.
	 *
	 * @param iterable<mixed> $nodes The nodes.
	 * @return array<string>
	 */
	private static function names( $nodes ): array {
		$names = array();
		foreach ( $nodes as $node ) {
			$names[] = strtolower( $node->localName );
		}
		return $names;
	}

	/**
	 * Calls a private method of the object.
	 *
	 * @param object $object The object.
	 * @param string $method The method.
	 * @return mixed
	 */
	private static function call( $object, string $method ) {
		$reflection = new ReflectionMethod( $object, $method );
		nunil_test_accessible( $reflection );
		return $reflection->invoke( $object );
	}

	public function test_style_attributes_of_svg_elements(): void {
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( self::PAGE );
		$this->assertSame( array( 'p', 'svg' ), self::names( $capture->get_nodes_w_inline_style() ) );

		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( self::PAGE );
		$this->assertSame( array( 'p', 'svg' ), self::names( $dom->get_nodes_w_inline_style() ) );
	}

	public function test_style_and_script_elements_inside_svg(): void {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( self::PAGE );
		$this->assertSame( array( 'style' ), self::names( self::call( $dom, 'get_internal_css' ) ) );
		$this->assertSame( array( 'script', 'script' ), self::names( self::call( $dom, 'get_inline_scripts' ) ) );
	}

	public function test_external_query_by_local_name(): void {
		$tag = new \NUNIL\Nunil_HTML_Tag( 'img-src', 'img', array( 'src' ) );
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$this->assertSame( "//*[local-name()='img'][(@src)]", $dom->build_xpath_query( $tag, true ) );
		$this->assertSame( '//img[(@src)]', $dom->build_xpath_query( $tag ) );
	}
}
