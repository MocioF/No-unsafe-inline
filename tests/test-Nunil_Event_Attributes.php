<?php declare(strict_types=1);
/**
 * Event handler attributes captured and moved to the injected script (list completed in 1.4.0).
 */
final class Nunil_Event_AttributesTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'no_unsafe_inline_event_attributes' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Names of the event attributes, in order.
	 *
	 * @return array<string>
	 */
	private static function names(): array {
		return array_column( ( new \NUNIL\Nunil_Event_Attributes() )->get_attributes(), 'attr' );
	}

	public function test_list_is_unique_and_well_formed(): void {
		$names = self::names();
		$this->assertSame( $names, array_values( array_unique( $names ) ), 'onerror was in two groups' );
		foreach ( $names as $name ) {
			$this->assertMatchesRegularExpression( '/^on[a-z]+$/', $name );
		}
	}

	public function test_groups_in_order(): void {
		$attributes = ( new \NUNIL\Nunil_Event_Attributes() )->get_attributes();
		$objects    = array_values( array_unique( array_column( $attributes, 'object' ) ) );
		$this->assertSame( array( 'body', 'form', 'keyboard', 'mouse', 'pointer', 'touch', 'drag', 'clipboard', 'media', 'animation', 'misc' ), $objects );
		foreach ( $objects as $object ) {
			$names  = array_column( ( new \NUNIL\Nunil_Event_Attributes() )->get_attributes( $object ), 'attr' );
			$sorted = $names;
			sort( $sorted );
			$this->assertSame( $sorted, $names, "Group $object in alphabetical order" );
		}
	}

	/**
	 * Attributes added in 1.4.0.
	 *
	 * @return array<string, array{string}>
	 */
	public function added(): array {
		$added = array( 'onmouseenter', 'onmouseleave', 'onauxclick', 'onbeforeinput', 'onbeforetoggle', 'oncancel', 'onclose', 'onscrollend', 'onpointerdown', 'onpointerup', 'onpointerenter', 'ongotpointercapture', 'ontouchstart', 'ontouchend', 'onanimationend', 'ontransitionend', 'onselectstart', 'onfullscreenchange', 'onunhandledrejection', 'onpageshow' );
		return array_combine( $added, array_map( fn( $a ) => array( $a ), $added ) );
	}

	/**
	 * @dataProvider added
	 */
	public function test_added_attribute( string $name ): void {
		$this->assertContains( $name, self::names() );
	}

	public function test_filter(): void {
		add_filter(
			'no_unsafe_inline_event_attributes',
			function ( $attributes ) {
				$attributes[] = array(
					'object' => 'custom',
					'attr'   => 'OnMyEvent',
				);
				$attributes[] = array( 'attr' => 'onclick' );
				$attributes[] = array( 'attr' => 'not-an-event' );
				$attributes[] = array( 'attr' => 'on' );
				$attributes[] = 'onstring';
				return array_values(
					array_filter(
						$attributes,
						function ( $a ) {
							return ! is_array( $a ) || 'onwheel' !== $a['attr'];
						}
					)
				);
			}
		);
		$attributes = ( new \NUNIL\Nunil_Event_Attributes() )->get_attributes();
		$names      = array_column( $attributes, 'attr' );
		$this->assertContains( 'onmyevent', $names );
		$this->assertNotContains( 'onwheel', $names );
		$this->assertNotContains( 'not-an-event', $names );
		$this->assertNotContains( 'on', $names );
		$this->assertNotContains( 'onstring', $names );
		$this->assertSame( 1, count( array_keys( $names, 'onclick', true ) ) );
		$this->assertSame( 'custom', $attributes[ array_search( 'onmyevent', $names, true ) ]['object'] );
	}

	public function test_nodes_and_rows(): void {
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html(
			'<!DOCTYPE html><html><head><title>t</title></head><body>'
			. '<div id="enter" onmouseenter="a()" onclick="b()">x</div>'
			. '<svg><rect id="r" onpointerdown="c()" width="1" height="1"/></svg>'
			. '<p one="1" onx="2" onclick="">no handler</p>'
			. '<button onclick="d()" onerror="e()" onblur="f()">y</button>'
			. '</body></html>'
		);
		$rows = array();
		foreach ( $capture->get_nodes_w_events() as $node ) {
			foreach ( $capture->get_event_handlers_in_node( $node ) as $row ) {
				$rows[] = $row['tagname'] . ' ' . $row['event_attribute'] . ' ' . $row['script'];
			}
		}
		$this->assertSame(
			array(
				// Order of the list, not of the markup: onclick (mouse) before onmouseenter (1.4.0).
				'div onclick b()',
				'div onmouseenter a()',
				'rect onpointerdown c()',
				// onerror (body) before onblur (form) before onclick (mouse), once each.
				'button onerror e()',
				'button onblur f()',
				'button onclick d()',
			),
			$rows
		);
	}
}
