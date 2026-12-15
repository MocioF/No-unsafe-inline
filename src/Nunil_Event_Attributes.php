<?php
/**
 * HTML Tags
 *
 * Class used to manage event attributes
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with methods used to create base -src rules for external content
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Event_Attributes {

	/**
	 * Returned array of event attributes
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    array<array<string>> An array of array of [tag] [attributes].
	 */
	private $attributes;


	/**
	 * The class constructor.
	 *
	 * Set the full array of event attributes.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		/*
		 * The event handler content attributes of the HTML standard (GlobalEventHandlers,
		 * WindowEventHandlers, DocumentAndElementEventHandlers) and of the specifications of
		 * pointer, touch, CSS animation and transition, selection and fullscreen events, each
		 * once. The list was completed in 1.4.0: until 1.3.x many of them (onmouseenter,
		 * the pointer events…) were neither captured nor moved to the injected script, and
		 * the policy blocked them. onfocusin and onfocusout are not event attributes in the
		 * browsers.
		 * The order of the list is the order of the rows of an element with more handlers.
		 */
		$groups = array(
			// Window events: WindowEventHandlers and the events of window written on <body> or <frameset>.
			'body'      => array(
				'onafterprint',
				'onbeforeprint',
				'onbeforeunload',
				'onerror',
				'onhashchange',
				'onlanguagechange',
				'onload',
				'onmessage',
				'onmessageerror',
				'onoffline',
				'ononline',
				'onpagehide',
				'onpagereveal',
				'onpageshow',
				'onpageswap',
				'onpopstate',
				'onrejectionhandled',
				'onresize',
				'onstorage',
				'onunhandledrejection',
				'onunload',
			),
			// Form and focus events.
			'form'      => array(
				'onbeforeinput',
				'onblur',
				'onchange',
				'oncontextmenu',
				'onfocus',
				'onformdata',
				'oninput',
				'oninvalid',
				'onreset',
				'onsearch',
				'onselect',
				'onsubmit',
			),
			// Keyboard events.
			'keyboard'  => array(
				'onkeydown',
				'onkeypress',
				'onkeyup',
			),
			// Mouse and wheel events.
			'mouse'     => array(
				'onauxclick',
				'onclick',
				'ondblclick',
				'onmousedown',
				'onmouseenter',
				'onmouseleave',
				'onmousemove',
				'onmouseout',
				'onmouseover',
				'onmouseup',
				'onmousewheel',
				'onwheel',
			),
			// Pointer events.
			'pointer'   => array(
				'ongotpointercapture',
				'onlostpointercapture',
				'onpointercancel',
				'onpointerdown',
				'onpointerenter',
				'onpointerleave',
				'onpointermove',
				'onpointerout',
				'onpointerover',
				'onpointerrawupdate',
				'onpointerup',
			),
			// Touch events.
			'touch'     => array(
				'ontouchcancel',
				'ontouchend',
				'ontouchmove',
				'ontouchstart',
			),
			// Drag and drop events.
			'drag'      => array(
				'ondrag',
				'ondragend',
				'ondragenter',
				'ondragleave',
				'ondragover',
				'ondragstart',
				'ondrop',
			),
			// Clipboard events.
			'clipboard' => array(
				'oncopy',
				'oncut',
				'onpaste',
			),
			// Media events (onerror is with the window events).
			'media'     => array(
				'onabort',
				'oncanplay',
				'oncanplaythrough',
				'oncuechange',
				'ondurationchange',
				'onemptied',
				'onended',
				'onloadeddata',
				'onloadedmetadata',
				'onloadstart',
				'onpause',
				'onplay',
				'onplaying',
				'onprogress',
				'onratechange',
				'onseeked',
				'onseeking',
				'onstalled',
				'onsuspend',
				'ontimeupdate',
				'onvolumechange',
				'onwaiting',
			),
			// CSS animation and transition events.
			'animation' => array(
				'onanimationcancel',
				'onanimationend',
				'onanimationiteration',
				'onanimationstart',
				'ontransitioncancel',
				'ontransitionend',
				'ontransitionrun',
				'ontransitionstart',
			),
			// Other events: dialogs, popovers, details, commands, scrolling, canvas, selection, fullscreen, slots, CSP.
			'misc'      => array(
				'onbeforematch',
				'onbeforetoggle',
				'oncancel',
				'onclose',
				'oncommand',
				'oncontextlost',
				'oncontextrestored',
				'onfullscreenchange',
				'onfullscreenerror',
				'onscroll',
				'onscrollend',
				'onsecuritypolicyviolation',
				'onselectionchange',
				'onselectstart',
				'onslotchange',
				'ontoggle',
			),
		);

		$this->attributes = array();
		foreach ( $groups as $object => $events ) {
			foreach ( $events as $attribute ) {
				$this->attributes[] = array(
					'object' => $object,
					'attr'   => $attribute,
				);
			}
		}

		/**
		 * Filters the event handler attributes captured and moved to the injected script.
		 *
		 * Each item is an array with the keys object (the group) and attr (the attribute,
		 * in lowercase). Items whose attr is not on followed by lowercase letters, and
		 * repeated attributes, are dropped.
		 *
		 * @since 1.4.0
		 * @param array<mixed> $attributes The event attributes (array{object: string, attr: string}).
		 */
		$filtered = apply_filters( 'no_unsafe_inline_event_attributes', $this->attributes );

		$this->attributes = array();
		$seen             = array();
		foreach ( (array) $filtered as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['attr'] ) || ! is_string( $item['attr'] ) ) {
				continue;
			}
			$attr = strtolower( $item['attr'] );
			if ( 1 !== preg_match( '/^on[a-z]+$/', $attr ) || isset( $seen[ $attr ] ) ) {
				continue;
			}
			$seen[ $attr ]      = true;
			$this->attributes[] = array(
				'object' => isset( $item['object'] ) && is_string( $item['object'] ) ? $item['object'] : 'misc',
				'attr'   => $attr,
			);
		}
	}

	/**
	 * Get array of event attributes, optionaly filtered by type of object
	 * https://www.w3schools.com/tags/ref_eventattributes.asp
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $filter_by One of 'body', 'form', 'keyboard', 'mouse', 'pointer', 'touch', 'drag', 'clipboard', 'media', 'animation', 'misc'.
	 * @return array<array<string>> An array of array of [triggers] [eventattributes].
	 */
	public function get_attributes( $filter_by = null ) {
		if ( ! $filter_by ) {
			return $this->attributes;
		} else {
			$new = array_filter(
				$this->attributes,
				function ( $myvar ) use ( $filter_by ) {
					return ( $myvar['object'] === $filter_by );
				}
			);
			return $new;
		}
	}
}
