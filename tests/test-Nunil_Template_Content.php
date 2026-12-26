<?php declare(strict_types=1);
/**
 * Content of the <template> elements (1.4.0).
 *
 * With Dom\HTMLDocument (PHP 8.4) the content of a <template> is not made of its children,
 * and the queries on the document did not find the <style> and <script> elements of the
 * declarative shadow roots (<template shadowrootmode>): never captured nor allowed, the
 * policy blocked them. The content is now moved into the children while the page is
 * processed, as with the other parsers, and put back before the HTML is written.
 *
 * The event handler and style attributes inside a template are left in place with every
 * parser: moved to the injected script and stylesheet they were lost.
 */
final class Nunil_Template_ContentTest extends \WP_UnitTestCase {

	const STYLE = 'p { color: rgb(0, 128, 0); }';

	const SCRIPT = 'var nunilTemplateScript = 1;';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private static function page( string $body ): string {
		return '<!DOCTYPE html><html><head><title>t</title></head><body>' . $body . '</body></html>';
	}

	/**
	 * A declarative shadow root with a template inside, cloned by a script.
	 *
	 * @return string
	 */
	private static function body(): string {
		return '<div id="host"><template shadowrootmode="open">'
			. '<style>' . self::STYLE . '</style>'
			. '<p style="font-weight: bold" onclick="go()">shadow</p>'
			. '<template id="inner"><script>' . self::SCRIPT . '</script></template>'
			. '</template></div>'
			. '<p style="color: red">document</p>';
	}

	/**
	 * Local names and text of the nodes of a list.
	 *
	 * @param iterable<mixed> $nodes The nodes.
	 * @return array<string>
	 */
	private static function names( $nodes ): array {
		$capture = new \NUNIL\Nunil_Capture();
		$names   = array();
		foreach ( $nodes as $node ) {
			// clean_text_content(): without the CDATA markers of HTML5DOMDocument.
			$names[] = strtolower( $node->localName ) . ':' . trim( $capture->clean_text_content( $node->textContent ) );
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

	public function test_style_and_script_elements_inside_templates_are_found(): void {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( self::page( self::body() ) );
		$this->assertSame( array( 'style:' . self::STYLE ), self::names( self::call( $dom, 'get_internal_css' ) ) );
		$this->assertSame( array( 'script:' . self::SCRIPT ), self::names( self::call( $dom, 'get_inline_scripts' ) ) );
	}

	public function test_attributes_inside_templates_are_left_out(): void {
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( self::page( self::body() ) );
		$this->assertSame( array( 'p:document' ), self::names( $capture->get_nodes_w_inline_style() ) );
		$this->assertSame( array(), self::names( $capture->get_nodes_w_events() ) );
	}

	public function test_template_content_is_written_back(): void {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( self::page( self::body() . '<table><tbody><template id="rows"><tr><td>1</td></tr></template></tbody></table>' ) );
		$dom->get_local_csp();
		$html = strval( $dom->get_manipulated() );

		$this->assertStringContainsString( '<p style="font-weight: bold" onclick="go()">shadow</p>', $html, 'Attributes inside a template left in place' );
		$this->assertMatchesRegularExpression( '#<template id="inner"><script[^>]*>' . preg_quote( self::SCRIPT, '#' ) . '</script></template></template>#', $html );
		$this->assertStringContainsString( '<template id="rows"><tr><td>1</td></tr></template>', $html, 'Rows of a table template' );
		$this->assertStringNotContainsString( 'nunil-fly-', substr( $html, 0, strpos( $html, '</template>' ) ) );
	}

	public function test_whitelisted_style_of_a_shadow_root_gets_the_nonce(): void {
		global $wpdb;
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( self::page( self::body() ) );
		$capture->capture_tags( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );

		$table = $wpdb->prefix . 'nunil_inline_scripts';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( 1, intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE tagname = 'style' AND script = %s", self::STYLE ) ) ), 'Captured' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( 1, intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE tagname = 'script' AND script = %s", self::SCRIPT ) ) ), 'Captured' );
		$wpdb->query( "UPDATE $table SET whitelist = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		wp_cache_flush();

		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( self::page( self::body() ) );
		$dom->get_local_csp();
		$html = strval( $dom->get_manipulated() );

		$this->assertMatchesRegularExpression( '#<template shadowrootmode="open"><style nonce="[^"]+">#', $html );
		$this->assertMatchesRegularExpression( '#<template id="inner"><script nonce="[^"]+">#', $html );
	}
}
