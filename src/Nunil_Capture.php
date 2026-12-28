<?php
/**
 * Capturing class
 *
 * Class used on capturing relevant tags.
 * Contains functions to populate the db tables.
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

use IvoPetkov\HTML5DOMDocument;
use IvoPetkov\HTML5DOMElement;
use Masterminds\HTML5;
use NUNIL\Nunil_Lib_Utils as Utils;
use NUNIL\Nunil_Exception;

use League\Uri\Http;
use League\Uri\Uri;
use League\Uri\Contracts\UriException;
use League\Uri\UriModifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Class with methods used on tags capturing
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Capture {


	/**
	 * The array of tag matches.
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    \DOMNodeList<\DOMNode>|\Dom\HTMLCollection|\DOMNodeList<\DOMElement> The DOMNodeList.
	 */
	private $matches;

	/**
	 * The page html source.
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string The HTML source of the page.
	 */
	public $htmlsource;

	/**
	 * The HTML5DOMDocument object.
	 *
	 * @since  1.0.0
	 * @access private
	 * @var   HTML5DOMDocument|\DOMDocument|\Dom\HTMLDocument A Dom Document object.
	 */
	public $domdocument;

	/**
	 * The HTML5 object.
	 *
	 * @since  1.2.4
	 * @access private
	 * @var    \Masterminds\HTML5|null Istance of Masterminds\HTML5 object.
	 */
	private $html5;

	/**
	 * A temporary counter to avoid double processing tags
	 *
	 * For each directive, the nodes already captured by a tag of that directive. A node is
	 * captured once for each directive: <video src poster> gives a source to media-src and
	 * one to img-src, an <iframe> to frame-src and to child-src.
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    array<string, array<string, bool>> For each directive, an associative array of bool to keep track if a node has been processed
	 */
	private $processed;

	/**
	 * SHA algo used to find scripts
	 *
	 * @since 1.0.0
	 * @access private
	 * @var string $hash_in_use One of 'sha256', 'sha384', 'sha512'
	 */
	private $hash_in_use;

	/**
	 * Lookups and pending writes of the capture in progress
	 *
	 * While a capture runs (begin_batch() … end_batch()) the IDs of the rows are looked up in maps
	 * loaded once from the database, instead of a query for every element, and the lastseen
	 * times of the occurrences are updated with one query at the end. Null outside a capture.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array{inline: array<string, int>|null, event: array<string, int>|null, external: array<string, int>|null, ext_pages: array<int, int>|null, occ: array<string, array<string, int>>, lastseen: array<int, true>}|null
	 */
	private $batch = null;

	/**
	 * The output displayed if a debug info is shown when WP_DISPLAY_DEBUG is true
	 *
	 * @since 1.2.1
	 * @access public
	 * @var string $debug_preamble Output displayed before <!DOCTYPE
	 */
	public $debug_preamble = '';

	/**
	 * The DOM method in use
	 *
	 * @since 1.2.4
	 * @access private
	 * @var string $dommethod One of 'PHP_DOM_HTMLDOC', 'IVOPETKOV', 'MASTERMINDS'
	 */
	protected $dommethod;

	/**
	 * The base URL of the document, used to resolve the relative URLs found in it
	 *
	 * Calculated at the first use (get_base_url()), reset when a new document is loaded.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var string|null
	 */
	private $base_url = null;

	/**
	 * Position of each event attribute in the list of Nunil_Event_Attributes
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, int>|null
	 */
	private $event_attributes_order = null;

	/**
	 * The <template> elements whose content expand_templates() has moved into their children
	 *
	 * In document order: a template inside another one comes after it.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var list<\Dom\Element>
	 */
	private $expanded_templates = array();

	/**
	 * Elements used as context to parse the content of a <template> (expand_templates())
	 *
	 * The content of a template is parsed as the content of a <div>; if the result is not
	 * the same, as the content of a <tbody> (rows) and of a <tr> (cells).
	 *
	 * @since 1.4.0
	 * @var array<string>
	 */
	const TEMPLATE_PARSE_CONTEXTS = array( 'div', 'tbody', 'tr' );

	/**
	 * XPath condition that leaves out the elements inside a <template>
	 *
	 * For the event handler and style attributes: they are moved to the script and to the
	 * stylesheet injected in the page (evh_script(), ils_allow_wl_hash()), which find the
	 * elements with document.querySelectorAll() and apply rules of the document. The content
	 * of a template is not in the document until a script clones it, and the elements of a
	 * shadow root (<template shadowrootmode>) are found neither by querySelectorAll() nor by
	 * the rules of the document: moved, the attributes were lost. They are left in place and
	 * allowed by hash, with 'unsafe-hashes' (NODES_IN_TEMPLATES). Until 1.3.x Masterminds and HTML5DOMDocument
	 * moved them, Dom\HTMLDocument did not see them.
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const NOT_IN_TEMPLATE = "[not(ancestor::*[local-name()='template'])]";

	/**
	 * Elements with event handler or style attributes: those outside the <template> elements
	 *
	 * Moved to the injected script and stylesheet (use_unsafe-hashes disabled).
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const NODES_OUTSIDE_TEMPLATES = 'outside';

	/**
	 * Elements with event handler or style attributes: those inside the <template> elements
	 *
	 * Allowed by hash: the injected script and stylesheet do not reach them.
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const NODES_IN_TEMPLATES = 'inside';

	/**
	 * Elements with event handler or style attributes: all (capture, use_unsafe-hashes, srcdoc)
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const NODES_ALL = 'all';

	/**
	 * Levels of srcdoc documents processed (iframes with srcdoc inside a srcdoc document)
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const SRCDOC_MAX_DEPTH = 3;

	/**
	 * The class constructor.
	 *
	 * Set the htmlsource attribute.
	 * Set the domdocument attribute.
	 * Load HTML source of the page.
	 * Set $hash_in_use to SHA algo used to search for scripts in db.
	 *
	 * @since 1.0.0
	 * @throws Nunil_Exception Exception raised when the plugin options are not set.
	 */
	public function __construct() {
		$this->dommethod = self::detect_method();
		switch ( $this->dommethod ) {
			case 'PHP_DOM_HTMLDOC':
				break;
			case 'IVOPETKOV':
				$this->domdocument                     = new HTML5DOMDocument();
				$this->domdocument->preserveWhiteSpace = true;
				break;
			case 'MASTERMINDS':
				$options     = array(
					'encode_entities' => false,
					'disable_html_ns' => true,
				);
				$this->html5 = new HTML5( $options );
				break;
		}

		$plugin_options = (array) get_option( 'no-unsafe-inline' );
		if ( ! empty( $plugin_options ) ) {
			$inline_scripts_mode = Utils::safe_strval( $plugin_options['inline_scripts_mode'] );
			if ( 'nonce' === $inline_scripts_mode ) {
				$this->hash_in_use = 'sha256';
			} else {
				$this->hash_in_use = $inline_scripts_mode;
			}
		} else {
			throw new Nunil_Exception( 'The option no-unsafe-inline has to be an array', 3010, 3 );
		}
	}

	/**
	 * Detect the method to use for DOMDocument
	 *
	 * @since 1.2.4
	 * @since 1.4.0 Public and static, to show the HTML parser in the support box.
	 * @return string One of 'PHP_DOM_HTMLDOC', 'IVOPETKOV', 'MASTERMINDS'
	 */
	public static function detect_method(): string {
		if ( version_compare( PHP_VERSION, '8.4.0' ) >= 0 ) {
			return 'PHP_DOM_HTMLDOC';
		}
		if ( version_compare( strval( LIBXML_VERSION ), '21309' ) <= 0 ) {
			return 'IVOPETKOV';
		}
		return 'MASTERMINDS';
	}

	/**
	 * Load the HTML into domdocument
	 *
	 * @since 1.0.0
	 * @param string $htmlsource The HTML source of the page.
	 * @return void
	 */
	public function load_html( $htmlsource ): void {
		$this->base_url           = null;
		$this->expanded_templates = array();
		if ( '' !== $htmlsource ) {
			$this->parse_html( $this->remove_debug_display( $htmlsource ) );
		}
	}

	/**
	 * Parses an HTML document into domdocument
	 *
	 * @since 1.4.0
	 * @param string $htmlsource The HTML source.
	 * @param bool   $srcdoc     True for the document of a srcdoc attribute: with Dom\HTMLDocument the
	 *                           <html>, <head> and <body> elements are created as in the browsers,
	 *                           so that a <style> before <body> is written in <head>.
	 * @return void
	 */
	private function parse_html( $htmlsource, $srcdoc = false ): void {
		switch ( $this->dommethod ) {
			case 'PHP_DOM_HTMLDOC':
				// $this->domdocument = \Dom\HTMLDocument::createFromString( $htmlsource, LIBXML_COMPACT | LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR | \Dom\HTML_NO_DEFAULT_NS );
				$this->domdocument = \Dom\HTMLDocument::createFromString( $htmlsource, $srcdoc ? LIBXML_COMPACT | LIBXML_NOERROR : LIBXML_COMPACT | LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR );
				$this->expand_templates();
				break;
			case 'IVOPETKOV':
				if ( $this->domdocument instanceof HTML5DOMDocument ) {
					$this->domdocument->loadHTML( $htmlsource, HTML5DOMDocument::ALLOW_DUPLICATE_IDS | HTML5DOMDocument::OPTIMIZE_HEAD | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED | LIBXML_BIGLINES );
				}
				break;
			case 'MASTERMINDS':
				if ( $this->html5 instanceof HTML5 ) {
					$this->domdocument = $this->html5->loadHTML( $htmlsource );
				}
				break;
		}
	}

	/**
	 * The <iframe> elements with a srcdoc attribute, in document order
	 *
	 * @since 1.4.0
	 * @return list<\DOMElement|\Dom\Element>
	 */
	protected function get_srcdoc_frames() {
		$frames = array();
		foreach ( $this->domdocument->getElementsByTagName( 'iframe' ) as $iframe ) {
			if ( '' !== trim( self::attribute_value( $iframe, 'srcdoc' ) ) ) {
				$frames[] = $iframe;
			}
		}
		return $frames;
	}

	/**
	 * Loads the document of a srcdoc attribute in place of the current one
	 *
	 * The base URL of a srcdoc document is that of the page, unless it has its own <base>.
	 * restore_document() puts back the page.
	 *
	 * @since 1.4.0
	 * @param string $srcdoc The value of the srcdoc attribute.
	 * @return array{domdocument: HTML5DOMDocument|\DOMDocument|\Dom\HTMLDocument, base_url: string|null, expanded_templates: list<\Dom\Element>} The state of the page.
	 */
	protected function swap_document( $srcdoc ) {
		$state                    = array(
			'domdocument'        => $this->domdocument,
			'base_url'           => $this->get_base_url(),
			'expanded_templates' => $this->expanded_templates,
		);
		$this->expanded_templates = array();
		if ( 'IVOPETKOV' === $this->dommethod ) {
			$this->domdocument                     = new HTML5DOMDocument();
			$this->domdocument->preserveWhiteSpace = true;
		}
		$this->parse_html( $srcdoc, true );
		$this->base_url = null;
		if ( 0 === $this->domdocument->getElementsByTagName( 'base' )->length ) {
			$this->base_url = $state['base_url'];
		}
		return $state;
	}

	/**
	 * Puts back the page after swap_document()
	 *
	 * @since 1.4.0
	 * @param array{domdocument: HTML5DOMDocument|\DOMDocument|\Dom\HTMLDocument, base_url: string|null, expanded_templates: list<\Dom\Element>} $state The state returned by swap_document().
	 * @return void
	 */
	protected function restore_document( $state ): void {
		$this->domdocument        = $state['domdocument'];
		$this->base_url           = $state['base_url'];
		$this->expanded_templates = $state['expanded_templates'];
	}

	/**
	 * Capture in the documents of the srcdoc attributes of the iframes
	 *
	 * A srcdoc document has the policy of the page: its <script>, <style>, external resources,
	 * event handlers and style attributes are captured as those of the page, with the same
	 * page URL. Its event handlers and style attributes are captured also with the option
	 * use_unsafe-hashes: they stay in place and are allowed by their hashes (see
	 * Nunil_Manipulate_DOM::manipulate_srcdoc_frames()). The srcdoc documents inside them
	 * are captured too, up to SRCDOC_MAX_DEPTH levels.
	 *
	 * @since 1.4.0
	 * @param array<Nunil_HTML_Tag> $tags  The captured tags.
	 * @param int                   $depth The level of the srcdoc documents (0 for those of the page).
	 * @return void
	 */
	public function capture_srcdoc_frames( $tags, $depth = 0 ): void {
		if ( $depth >= self::SRCDOC_MAX_DEPTH || ! is_object( $this->domdocument ) ) { // @phpstan-ignore function.alreadyNarrowedType
			return;
		}
		$frames = $this->get_srcdoc_frames();
		if ( empty( $frames ) ) {
			return;
		}
		$started = $this->begin_batch();
		foreach ( $frames as $iframe ) {
			$state = $this->swap_document( self::attribute_value( $iframe, 'srcdoc' ) );
			try {
				$this->capture_tags( $tags );
				$this->capture_handlers();
				$this->capture_inline_style();
				$this->capture_srcdoc_frames( $tags, $depth + 1 );
			} finally {
				$this->restore_document( $state );
			}
		}
		if ( $started ) {
			$this->end_batch();
		}
	}

	/**
	 * Moves the content of the <template> elements into their children (Dom\HTMLDocument)
	 *
	 * Dom\HTMLDocument (PHP 8.4) parses as the browsers: the content of a <template> is not
	 * made of its children but of a document fragment that PHP does not expose (no
	 * $template->content), and that the queries on the document (XPath,
	 * getElementsByTagName()) do not see. So the <style> and <script> elements of the
	 * declarative shadow roots (<template shadowrootmode="open">) and of the templates that
	 * scripts clone were neither captured nor allowed, and the policy blocked them. With
	 * Masterminds and HTML5DOMDocument the content of a <template> is made of its children.
	 *
	 * Here the content (innerHTML) is parsed in an element of the document and moved into the
	 * children of the <template>, as with the other parsers; collapse_templates() puts it back
	 * before the HTML is written (saveHtml() writes the content, not the children). A content
	 * that the parse in a <div>, <tbody> or <tr> does not give back unchanged (e.g. a lone
	 * <td> or <col>) is left in the template, not seen as until 1.3.x. The templates inside
	 * a template are found and expanded after it.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	protected function expand_templates(): void {
		if ( ! $this->domdocument instanceof \Dom\HTMLDocument ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
		$templates = $this->domdocument->getElementsByTagName( 'template' );
		$index     = 0;
		$template  = $templates->item( $index );
		while ( $template instanceof \Dom\Element ) {
			$source = $template->innerHTML;
			if ( '' !== $source && 0 === $template->childNodes->length ) {
				foreach ( self::TEMPLATE_PARSE_CONTEXTS as $context ) {
					$box            = $this->domdocument->createElement( $context );
					$box->innerHTML = $source;
					if ( $box->innerHTML === $source ) {
						$template->innerHTML = '';
						while ( null !== $box->firstChild ) {
							$template->appendChild( $box->firstChild );
						}
						$this->expanded_templates[] = $template;
						break;
					}
				}
			}
			// The live list now holds also the templates moved into this one, after it.
			++$index;
			$template = $templates->item( $index );
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Puts back into the content of the <template> elements the children moved by expand_templates()
	 *
	 * The templates inside other templates first (reverse document order), so that their
	 * content is in the innerHTML of the outer ones.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	protected function collapse_templates(): void {
		if ( ! $this->domdocument instanceof \Dom\HTMLDocument ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
		foreach ( array_reverse( $this->expanded_templates ) as $template ) {
			$box = $this->domdocument->createElement( 'div' );
			while ( null !== $template->firstChild ) {
				$box->appendChild( $template->firstChild );
			}
			$template->innerHTML = $box->innerHTML;
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->expanded_templates = array();
	}

	/**
	 * Removes the output displayed before <!DOCTYPE
	 *
	 * @since 1.2.1
	 * @param string $mystring The string parsed (html output of the WP Process).
	 * @return string
	 */
	private function remove_debug_display( $mystring ): string {
		$mypos = strpos( $mystring, '<!DOCTYPE' );
		if ( false !== $mypos && 0 !== $mypos ) {
			$preamble             = substr( $mystring, 0, $mypos );
			$this->debug_preamble = $preamble;
			$mystring             = substr( $mystring, $mypos );
		}
		return $mystring;
	}

	/**
	 * Perform capture for each tag in array
	 *
	 * @since  1.0.0
	 * @access public
	 * @param  array<Nunil_HTML_Tag> $tags An array of $tag istances of NUNIL\Nunil_HTML_Tag object.
	 * @return void
	 */
	public function capture_tags( $tags ): void {
		$started  = $this->begin_batch();
		$tagnames = $this->get_tags_by_tagname( $tags );

		foreach ( $tagnames as $tagname => $taglist ) {
			$this->capture_tag( $tagname, $taglist );
		}
		if ( $started ) {
			$this->end_batch();
		}
	}

	/**
	 * Capture tags with event handlers
	 *
	 * @since  1.0.0
	 * @access public
	 * @return void
	 */
	public function capture_handlers(): void {
		$started = $this->begin_batch();
		$rows    = $this->get_event_handlers_in_page();
		$this->put_handlers_in_db( $rows );
		if ( $started ) {
			$this->end_batch();
		}
		Utils::set_last_modified( 'event_handlers' );
	}

	/**
	 * Capture tags with inline sytle
	 *
	 * @since  1.0.0
	 * @access public
	 * @return void
	 */
	public function capture_inline_style(): void {
		$started = $this->begin_batch();
		$rows    = $this->get_inline_style_in_page();
		$this->put_styles_in_db( $rows );
		if ( $started ) {
			$this->end_batch();
		}
		Utils::set_last_modified( 'inline_scripts' );
	}

	/**
	 * Starts the lookups in memory for a capture
	 *
	 * @since 1.4.0
	 * @return bool True if this call started the batch (and has to end it).
	 */
	protected function begin_batch() {
		if ( null !== $this->batch ) {
			return false;
		}
		$this->batch = array(
			'inline'    => null,
			'event'     => null,
			'external'  => null,
			'ext_pages' => null,
			'occ'       => array(),
			'lastseen'  => array(),
		);
		return true;
	}

	/**
	 * Ends the lookups in memory and writes the pending lastseen times
	 *
	 * @since 1.4.0
	 * @return void
	 */
	protected function end_batch() {
		if ( null === $this->batch ) {
			return;
		}
		$occurrence_ids = array_keys( $this->batch['lastseen'] );
		$this->batch    = null;
		Nunil_Lib_Db::update_lastseen_many( $occurrence_ids );
	}

	/**
	 * Returns the ID of an inline script or style, or null if it is not in the database
	 *
	 * In a capture the ID is looked up in a map loaded once; a content not in the map (for
	 * example inserted meanwhile by another process) is looked up in the database as before.
	 *
	 * @since 1.4.0
	 * @param string $tagname The tag name.
	 * @param string $hash    The hash of the content.
	 * @return int|null
	 */
	private function find_inl_id( $tagname, $hash ) {
		if ( null === $this->batch ) {
			return Nunil_Lib_Db::get_inl_id( $tagname, $hash );
		}
		if ( null === $this->batch['inline'] ) {
			$this->batch['inline'] = Nunil_Lib_Db::get_inl_ids_by_hash( $this->hash_in_use );
		}
		$key = $tagname . "\0" . $hash;
		if ( isset( $this->batch['inline'][ $key ] ) ) {
			return $this->batch['inline'][ $key ];
		}
		$id = Nunil_Lib_Db::get_inl_id( $tagname, $hash );
		if ( null !== $id ) {
			$this->batch['inline'][ $key ] = $id;
		}
		return $id;
	}

	/**
	 * Returns the ID of an event handler, or null if it is not in the database
	 *
	 * @since 1.4.0
	 * @param array<string, string> $row  The event handler (tagname, tagid, event_attribute).
	 * @param string                $hash The hash of the handler.
	 * @return int|null
	 */
	private function find_evh_id( $row, $hash ) {
		if ( null === $this->batch ) {
			return Nunil_Lib_Db::get_evh_id( $row['tagname'], $row['tagid'], $row['event_attribute'], $hash );
		}
		if ( null === $this->batch['event'] ) {
			$this->batch['event'] = Nunil_Lib_Db::get_evh_ids_by_hash( $this->hash_in_use );
		}
		$key = implode( "\0", array( $row['tagname'], $row['tagid'], $row['event_attribute'], $hash ) );
		if ( isset( $this->batch['event'][ $key ] ) ) {
			return $this->batch['event'][ $key ];
		}
		$id = Nunil_Lib_Db::get_evh_id( $row['tagname'], $row['tagid'], $row['event_attribute'], $hash );
		if ( null !== $id ) {
			$this->batch['event'][ $key ] = $id;
		}
		return $id;
	}

	/**
	 * Returns the ID of an external resource, or null if it is not in the database
	 *
	 * @since 1.4.0
	 * @param string $directive  The directive.
	 * @param string $tagname    The tag name.
	 * @param string $src_attrib The URL.
	 * @return int|null
	 */
	private function find_ext_id( $directive, $tagname, $src_attrib ) {
		if ( null === $this->batch ) {
			return Nunil_Lib_Db::get_ext_id( $directive, $tagname, $src_attrib );
		}
		if ( null === $this->batch['external'] ) {
			$this->batch['external'] = Nunil_Lib_Db::get_ext_ids();
		}
		$key = implode( "\0", array( $directive, $tagname, $src_attrib ) );
		if ( isset( $this->batch['external'][ $key ] ) ) {
			return $this->batch['external'][ $key ];
		}
		$id = Nunil_Lib_Db::get_ext_id( $directive, $tagname, $src_attrib );
		if ( null !== $id ) {
			$this->batch['external'][ $key ] = $id;
		}
		return $id;
	}

	/**
	 * Keeps the ID of a row just inserted, so that the same content is found again in the capture
	 *
	 * @since 1.4.0
	 * @param 'inline'|'event'|'external' $map The map.
	 * @param string                      $key The key of the row in the map.
	 * @param int                         $id  The ID.
	 * @return void
	 */
	private function remember_id( $map, $key, $id ) {
		if ( null === $this->batch || 0 >= $id ) {
			return;
		}
		switch ( $map ) {
			case 'inline':
				if ( null !== $this->batch['inline'] ) {
					$this->batch['inline'][ $key ] = $id;
				}
				break;
			case 'event':
				if ( null !== $this->batch['event'] ) {
					$this->batch['event'][ $key ] = $id;
				}
				break;
			case 'external':
				if ( null !== $this->batch['external'] ) {
					$this->batch['external'][ $key ] = $id;
				}
				break;
		}
	}

	/**
	 * Records that an item has been seen in a page
	 *
	 * Inserts the occurrence if it is not recorded yet, otherwise updates its lastseen time (in a
	 * capture, with one query at the end of the capture). In a capture the occurrences of the page
	 * are read with one query.
	 *
	 * @since 1.4.0
	 * @param int         $id         The item ID.
	 * @param string      $tbl_string The table of the item (inline_scripts, event_handlers, external_scripts).
	 * @param string|null $page_url   The page URL; null for the current page.
	 * @param bool        $is_new     True if the item has just been inserted (no occurrence to look up).
	 * @return void
	 */
	private function record_occurrence( $id, $tbl_string, $page_url = null, $is_new = false ) {
		if ( null === $this->batch ) {
			$occurrence_id = $is_new ? null : Nunil_Lib_Db::get_occ_id( $id, $tbl_string, $page_url );
			if ( is_null( $occurrence_id ) ) {
				Nunil_Lib_Db::insert_occ_in_db( $id, $tbl_string, $page_url );
			} else {
				Nunil_Lib_Db::update_lastseen( $occurrence_id );
			}
			return;
		}
		$page_url = is_null( $page_url ) ? Utils::get_page_url() : $page_url;
		if ( ! isset( $this->batch['occ'][ $page_url ] ) ) {
			$this->batch['occ'][ $page_url ] = Nunil_Lib_Db::get_occ_ids_for_page( $page_url );
		}
		$key = $tbl_string . "\0" . intval( $id );
		if ( ! $is_new && isset( $this->batch['occ'][ $page_url ][ $key ] ) ) {
			$this->batch['lastseen'][ $this->batch['occ'][ $page_url ][ $key ] ] = true;
		} else {
			$occurrence_id = Nunil_Lib_Db::insert_occ_in_db( $id, $tbl_string, $page_url );
			if ( 0 < $occurrence_id ) {
				$this->batch['occ'][ $page_url ][ $key ] = $occurrence_id;
			}
		}
	}

	/**
	 * Get event handlers to be inserted in db
	 *
	 * @since  1.0.0
	 * @access public
	 * @param \DOMNodeList<\DOMNode>|\Dom\NodeList<\Dom\Node> $nodelist A DOMNodeList.
	 * @return list<array<string, string>>
	 */
	public function get_event_handlers_in_page( $nodelist = null ) {
		if ( ! isset( $nodelist ) ) {
			// Also inside the templates: allowed by hash (since 1.4.0).
			$nodelist = $this->get_nodes_w_events( self::NODES_ALL );
		}
		$all_rows = array();
		if ( $nodelist ) {
			foreach ( $nodelist as $node ) {
				if ( $node instanceof \DOMElement || $node instanceof \Dom\Element ) {
					$rows     = $this->get_event_handlers_in_node( $node );
					$all_rows = array_merge( $all_rows, $rows );
				}
			}
		}
		return $all_rows;
	}

	/**
	 * Get inline styles to be inserted in db
	 *
	 * @since 1.0.0
	 * @access public
	 * @param \DOMNodeList<\DOMNode>|\Dom\NodeList<\Dom\Node> $nodelist A DOMNodeList.
	 * @return list<array<string, string>>
	 */
	public function get_inline_style_in_page( $nodelist = null ) {
		if ( ! isset( $nodelist ) ) {
			// Also inside the templates: allowed by hash (since 1.4.0).
			$nodelist = $this->get_nodes_w_inline_style( self::NODES_ALL );
		}
		$all_rows = array();
		if ( $nodelist ) {
			foreach ( $nodelist as $node ) {
				if ( $node instanceof \DOMElement || $node instanceof \Dom\Element ) {
					$row = $this->get_inline_style_in_node( $node );
					if ( false !== $row ) {
						$all_rows[] = $row;
					}
				}
			}
		}
		return $all_rows;
	}

	/**
	 * Loops for all rows to be inserted in event_handlers table
	 * and insert them.
	 *
	 * @since  1.0.0
	 * @access private
	 * @param list<array<string, string>> $rows An array of row array.
	 * @return void
	 */
	private function put_handlers_in_db( $rows ): void {
		foreach ( $rows as $row ) {
			$this->insert_handler_in_db( $row );
		}
	}

	/**
	 * Loops for all rows to be inserted in inline table for inline styles
	 * and insert them.
	 *
	 * @since  1.0.0
	 * @access private
	 * @param list<array<string, string>> $rows An array of row array.
	 * @return void
	 */
	private function put_styles_in_db( $rows ): void {
		foreach ( $rows as $row ) {
			$this->insert_inline_content_in_db( 'style-src', $row['tagname'], $row['script'] );
		}
	}

	/**
	 * Insert an event handlers in event_handlers table.
	 *
	 * @since  1.0.0
	 * @access private
	 * @param array<string, string> $row Associative array of values to be inserted in db.
	 * @return void
	 */
	private function insert_handler_in_db( $row ): void {
		switch ( $this->hash_in_use ) {
			case 'sha256':
				$hash = self::calculate_hash( 'sha256', $row['script'], true );
				break;
			case 'sha384':
				$hash = self::calculate_hash( 'sha384', $row['script'], true );
				break;
			case 'sha512':
				$hash = self::calculate_hash( 'sha512', $row['script'], true );
				break;
			default:
				$hash = self::calculate_hash( 'sha256', $row['script'], true );
				break;
		}
		if ( $hash ) {
			$event_script_id = $this->find_evh_id( $row, $hash );
		} else {
			$event_script_id = null;
		}

		if ( is_null( $event_script_id ) ) {// The script is not in the db.

			$event_script_id = Nunil_Lib_Db::insert_evh_in_db( $row );
			if ( 0 >= $event_script_id ) {
				// Not inserted (logged by insert_evh_in_db()): no occurrence of a missing row.
				return;
			}
			if ( $hash ) {
				$this->remember_id( 'event', implode( "\0", array( $row['tagname'], $row['tagid'], $row['event_attribute'], $hash ) ), $event_script_id );
			}

			$this->record_occurrence( $event_script_id, 'event_handlers', null, true );
		} else {
			// The script is already in the db: insert its occurrence in the page or update the timestamp.
			$this->record_occurrence( $event_script_id, 'event_handlers' );
		}
	}

	/**
	 * Get event in node
	 *
	 * @since  1.0.0
	 * @access public
	 * @param  \DOMElement|\Dom\Element $node The element we are processing.
	 * @return list<array{"tagname": string, "tagid": string, "event_attribute": string, "script": string}> An array of associative arrays: [tag], [id], [event_attribute], [script].
	 */
	public function get_event_handlers_in_node( $node ) {
		if ( null === $this->event_attributes_order ) {
			$this->event_attributes_order = array();
			$event_attributes             = new Nunil_Event_Attributes();
			foreach ( $event_attributes->get_attributes() as $index => $attribute ) {
				$this->event_attributes_order[ $attribute['attr'] ] = $index;
			}
		}

		/*
		 * The attributes of the node, in the order of the list (each attribute is in the
		 * list once: onerror was in two groups until 1.4.0).
		 */
		$found = array();
		foreach ( $node->attributes as $attribute ) {
			$name = strtolower( $attribute->name );
			if ( isset( $this->event_attributes_order[ $name ] ) && $attribute->value ) {
				$found[ $this->event_attributes_order[ $name ] ] = $name;
			}
		}
		ksort( $found );

		$rows = array();
		foreach ( $found as $name ) {
			$rows[] = array(
				'tagname'         => strtolower( $node->nodeName ),
				'tagid'           => strval( $node->getAttribute( 'id' ) ),
				'event_attribute' => $name,
				'script'          => self::attribute_value( $node, $name ),
			);
		}
		return $rows;
	}

	/**
	 * Get inline style in node
	 *
	 * @since 1.0.0
	 * @access public
	 * @param \DOMElement|\Dom\Element $node The node we are processing.
	 * @return array{tagname: string, script: string}|false An array of associative arrays: [tag], [id], [attribute], [script], [sha-256].
	 */
	public function get_inline_style_in_node( $node ) {
		$attribute = 'style';
		if ( $node->hasAttribute( $attribute ) ) {
			$row = array(
				'tagname' => strtolower( $node->nodeName ),
				'script'  => self::attribute_value( $node, $attribute ),
			);
			return $row;
		}
		return false;
	}

	/**
	 * The value of an attribute, with its character references decoded as in the browsers
	 *
	 * HTML5DOMDocument replaces the character references of the source with markers and its
	 * getAttribute() decodes them with html_entity_decode() and its default flags: until
	 * PHP 8.0 &#039; (written by esc_attr() for ') was not decoded, so the event handlers
	 * and style attributes with quotes were captured, hashed and moved with &#039; in their
	 * code; &apos; and the other HTML5 names are not decoded with any PHP version. Here the
	 * markers are decoded with ENT_QUOTES | ENT_HTML5. The other parsers decode the references
	 * while parsing.
	 *
	 * @since 1.4.0
	 * @param \DOMElement|\Dom\Element $node The element.
	 * @param string                   $name The name of the attribute.
	 * @return string
	 */
	protected static function attribute_value( $node, $name ) {
		if ( ! $node instanceof HTML5DOMElement ) {
			return strval( $node->getAttribute( $name ) );
		}
		$attribute = $node->getAttributeNode( $name );
		if ( ! $attribute instanceof \DOMAttr ) {
			return '';
		}
		$value = $attribute->value;
		if ( false === strpos( $value, 'html5-dom-document-internal-entity' ) ) {
			return $value;
		}
		return (string) preg_replace_callback(
			'/html5-dom-document-internal-entity([12])-(.*?)-end/',
			function ( $matches ) {
				return html_entity_decode( ( '1' === $matches[1] ? '&' : '&#' ) . $matches[2] . ';', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
			},
			$value
		);
	}

	/**
	 * Get nodes with event attributes
	 *
	 * @since  1.0.0
	 * @since  1.4.0 Argument $templates.
	 * @access public
	 * @param string $templates NODES_OUTSIDE_TEMPLATES, NODES_IN_TEMPLATES or NODES_ALL.
	 * @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode>|\Dom\NodeList<\Dom\Node>|false A DOMNodeList
	 */
	public function get_nodes_w_events( $templates = self::NODES_OUTSIDE_TEMPLATES ) {
		/*
		 * Elements with an attribute whose name starts with on: get_event_handlers_in_node()
		 * keeps only the event attributes. A query with one condition for each event
		 * attribute took ~10 ms on a page of 1 300 elements (and grows with the list), this
		 * one ~0.5 ms. * matches the elements of every namespace (also SVG and MathML).
		 * $templates: see NODES_OUTSIDE_TEMPLATES, NODES_IN_TEMPLATES and NODES_ALL.
		 */
		$x_path_query = "//*[@*[starts-with(name(), 'on')]]" . self::template_condition( $templates );
		if ( $this->domdocument instanceof \Dom\HTMLDocument ) {
			$x = new \Dom\XPath( $this->domdocument );
		} else {
			$x = new \DOMXPath( $this->domdocument );
		}

		$nodelist = $x->query( $x_path_query );
		return $nodelist;
	}

	/**
	 * Get nodes with style attributes
	 *
	 * @since  1.0.0
	 * @since  1.4.0 Argument $templates.
	 * @access public
	 * @param string $templates NODES_OUTSIDE_TEMPLATES, NODES_IN_TEMPLATES or NODES_ALL.
	 * @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode>|\Dom\NodeList<\Dom\Node>|false A DOMNodeList
	 */
	public function get_nodes_w_inline_style( $templates = self::NODES_OUTSIDE_TEMPLATES ) {
		/*
		 * * matches the elements of every namespace: with Dom\HTMLDocument also SVG and
		 * MathML elements (e.g. <svg style="fill: none"> in the icons of the WordPress
		 * administration), as with the other parsers. Until 1.3.x the query was
		 * xhtml:*[@style] with Dom\HTMLDocument: those style attributes were neither captured
		 * nor moved, and the policy blocked them.
		 * $templates: see NODES_OUTSIDE_TEMPLATES, NODES_IN_TEMPLATES and NODES_ALL.
		 */
		$x_path_query = '//*[@style]' . self::template_condition( $templates );
		if ( $this->domdocument instanceof \Dom\HTMLDocument ) {
			$x = new \Dom\XPath( $this->domdocument );
		} else {
			$x = new \DOMXPath( $this->domdocument );
		}

		$nodelist = $x->query( $x_path_query );

		return $nodelist;
	}

	/**
	 * XPath condition on the <template> ancestors
	 *
	 * @since 1.4.0
	 * @param string $templates NODES_OUTSIDE_TEMPLATES, NODES_IN_TEMPLATES or NODES_ALL.
	 * @return string
	 */
	private static function template_condition( $templates ) {
		switch ( $templates ) {
			case self::NODES_ALL:
				return '';
			case self::NODES_IN_TEMPLATES:
				return "[ancestor::*[local-name()='template']]";
			default:
				return self::NOT_IN_TEMPLATE;
		}
	}

	/**
	 * Returns an array of array key=tagname, values = array_n of obj $tags
	 *
	 * This is useful to speed up capturing avoiding to parse tags if
	 * yet processed.
	 * By processing for external first and then for inline, we could
	 * not avoid to double entry a node that has both $stored_attr and
	 * TextContent.
	 *
	 * @since  1.0.0
	 * @access protected
	 * @param  array<Nunil_HTML_Tag> $tags An array of obj $tag istances
	 * of Nunil_HTML_Tag object.
	 * @return array<array<Nunil_HTML_Tag>>
	 */
	protected function get_tags_by_tagname( $tags ) {
		$tagnames = array();
		foreach ( $tags as $tag ) {
			$name                = $tag->get_name();
			$tagnames[ $name ][] = $tag;
		}
		/**
		 * To avoid inserting in inline db tags with childs and
		 * textcontent we process tag with childs, first.
		 */
		foreach ( $tagnames as &$tagname ) {
			usort( $tagname, array( $this, 'sort_tag_by_child_first' ) );
		}
		return $tagnames;
	}

	/**
	 * Order tags by has_child()
	 *
	 * @param  Nunil_HTML_Tag $a An obj $tag istances of NUNIL\HTML_Tag object.
	 * @param  Nunil_HTML_Tag $b An obj $tag istances of NUNIL\HTML_Tag object.
	 * @return int
	 */
	private function sort_tag_by_child_first( $a, $b ) {
		$a_has_childs = $a->has_childs();
		$b_has_childs = $b->has_childs();
		if ( $a_has_childs === $b_has_childs ) {
			return 0;
		}

		// Here one tag has children and the other has not.
		return $a_has_childs ? -1 : 1;
	}

	/**
	 * Searchs HTML tag in string
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  string                $tagname An HTML tagname.
	 * @param  array<Nunil_HTML_Tag> $taglist An array of $tag obj, with the same tagname.
	 * @return void
	 */
	private function capture_tag( $tagname, $taglist ): void {
		unset( $this->matches );
		$nodelist      = $this->domdocument->getElementsByTagName( $tagname );
		$this->matches = $nodelist;

		unset( $this->processed );
		$this->processed = array();

		foreach ( $taglist as $tag ) {
			$this->put_tags_in_database( $tag );
		}
	}

	/**
	 * Calculate base64 encoded hash for string
	 *
	 * @since  1.0.0
	 * @access public
	 * @param  string $algo    One of CSP supported algo: sha256, sha384, sha512.
	 * @param  string $content String to be hashed (the inline tag content).
	 * @param  bool   $utf8    Convert (true) the string to UTF8, before calculating hash.
	 * @return string|false    The hased string.
	 */
	public static function calculate_hash( $algo, $content, $utf8 = false ) {
		$haystack = array( 'sha256', 'sha384', 'sha512' );
		if ( in_array( $algo, $haystack, true ) ) {
			/**
			 * See https://w3c.github.io/webappsec-csp/#external-hash
			 *
			 * Note: The CSP spec specifies that the contents of an inline script element or event handler
			 * needs to be encoded using UTF-8 encode before computing its hash. [SRI] computes the hash
			 * on the raw resource that is being fetched instead. This means that it is possible for the hash
			 * needed to allow an inline script block to be different that the hash needed to allow an external
			 * script even if they have identical contents.
			 */
			if ( $utf8 ) {
				/**
				 * Converting newlines to \n.
				 * It seems what FF and Chrome do.
				 * More evidence needed.
				 */
				$content = preg_replace( '~\R~u', "\n", $content );

				if ( is_null( $content ) ) {
					return false;
				}
				if ( ! mb_check_encoding( $content, 'utf8' ) ) {
					// Fix PHP8.2 deprecation: https://php.watch/versions/8.2/utf8_encode-utf8_decode-deprecated#utf8_encode-replace .
					$content = mb_convert_encoding( $content, 'UTF-8', mb_list_encodings() );
					if ( false === $content ) {
						return false;
					}
				}
			}
			$base64 = base64_encode( hash( $algo, $content, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			return $base64;
		} else {
			return false;
		}
	}

	/**
	 * Values of the type attribute of the <script> elements run by browsers
	 *
	 * The JavaScript MIME type essences (classic scripts) and the types module, importmap
	 * and speculationrules. A <script> with another type is a data block: browsers do not
	 * run it and the CSP does not apply to it (e.g. application/ld+json, text/template).
	 *
	 * @see https://html.spec.whatwg.org/multipage/scripting.html#prepare-the-script-element
	 * @see https://mimesniff.spec.whatwg.org/#javascript-mime-type
	 * @since 1.3.1
	 * @var array<string>
	 */
	const SCRIPT_TYPES = array(
		'application/ecmascript',
		'application/javascript',
		'application/x-ecmascript',
		'application/x-javascript',
		'text/ecmascript',
		'text/javascript',
		'text/javascript1.0',
		'text/javascript1.1',
		'text/javascript1.2',
		'text/javascript1.3',
		'text/javascript1.4',
		'text/javascript1.5',
		'text/jscript',
		'text/livescript',
		'text/x-ecmascript',
		'text/x-javascript',
		'module',
		'importmap',
		'speculationrules',
	);

	/**
	 * Checks if a <script> element is run by browsers, or is a data block
	 *
	 * As in the HTML standard: without type (or with an empty type) the type is given by the
	 * legacy language attribute ("text/" + language), if not empty; then the type, trimmed and
	 * case-insensitive, has to be one of SCRIPT_TYPES.
	 *
	 * @since 1.3.1
	 * @access public
	 * @param \DOMElement|\Dom\Element $node The <script> element.
	 * @return bool
	 */
	public static function is_script_run( $node ) {
		$type = $node->hasAttribute( 'type' ) ? strval( $node->getAttribute( 'type' ) ) : null;
		if ( is_null( $type ) ) {
			$language = $node->hasAttribute( 'language' ) ? strval( $node->getAttribute( 'language' ) ) : '';
			if ( '' === $language ) {
				return true;
			}
			$type = 'text/' . $language;
		}
		$type = strtolower( trim( $type, " \t\n\f\r" ) );
		return '' === $type || in_array( $type, self::SCRIPT_TYPES, true );
	}

	/**
	 * Returns the XPath condition that selects the <script> elements run by browsers
	 *
	 * Same rules of is_script_run().
	 *
	 * @since 1.3.1
	 * @access protected
	 * @return string
	 */
	protected static function xpath_script_run_condition() {
		$lower    = static function ( $expr ) {
			return 'translate(normalize-space(' . $expr . '), \'ABCDEFGHIJKLMNOPQRSTUVWXYZ\', \'abcdefghijklmnopqrstuvwxyz\')';
		};
		$in_types = static function ( $expr ) {
			$conditions = array();
			foreach ( array_merge( array( '' ), self::SCRIPT_TYPES ) as $type ) {
				$conditions[] = $expr . '=\'' . $type . '\'';
			}
			return '(' . implode( ' or ', $conditions ) . ')';
		};
		return '((not(@type) and (not(@language) or @language=\'\' or ' . $in_types( $lower( 'concat(\'text/\', @language)' ) ) . '))'
			. ' or (@type and ' . $in_types( $lower( '@type' ) ) . '))';
	}

	/**
	 * Attributes whose value is a set of space-separated keywords
	 *
	 * For these attributes a needed value matches if it is one of the keywords, without
	 * regard to case: <link rel="shortcut icon"> has the keyword "icon".
	 *
	 * @since 1.3.1
	 * @var array<string>
	 */
	const KEYWORD_ATTRIBUTES = array( 'rel' );

	/**
	 * Checks if an attribute value matches a needed value
	 *
	 * @since 1.3.1
	 * @access protected
	 * @param string $node_value The value of the attribute in the node.
	 * @param string $attr       The name of the attribute.
	 * @param string $value      The needed value.
	 * @return bool
	 */
	protected static function attribute_has_value( $node_value, $attr, $value ) {
		if ( in_array( strtolower( $attr ), self::KEYWORD_ATTRIBUTES, true ) ) {
			$keywords = preg_split( '/\s+/', strtolower( trim( $node_value ) ), -1, PREG_SPLIT_NO_EMPTY );
			return is_array( $keywords ) && in_array( strtolower( trim( $value ) ), $keywords, true );
		}
		return $node_value === $value;
	}

	/**
	 * Returns the XPath condition for a needed attribute value
	 *
	 * Same rules of attribute_has_value(): '*' matches any value, the attributes in
	 * KEYWORD_ATTRIBUTES match by keyword.
	 *
	 * @since 1.3.1
	 * @access protected
	 * @param string $attr   The name of the attribute.
	 * @param string $value  The needed value.
	 * @param bool   $negate True to select the nodes that do not match.
	 * @return string
	 */
	protected static function xpath_attribute_condition( $attr, $value, $negate = false ) {
		$value = trim( $value );
		if ( '*' === $value ) {
			$condition = '@' . $attr;
		} elseif ( in_array( strtolower( $attr ), self::KEYWORD_ATTRIBUTES, true ) ) {
			$condition = 'contains(concat(\' \', translate(normalize-space(@' . $attr . '), \'ABCDEFGHIJKLMNOPQRSTUVWXYZ\', \'abcdefghijklmnopqrstuvwxyz\'), \' \'), \' ' . strtolower( $value ) . ' \')';
		} else {
			$condition = '@' . $attr . '=\'' . $value . '\'';
		}
		return ( $negate ? 'not(' : '(' ) . $condition . ')';
	}

	/**
	 * Checks if node has the attrs and values in $attrs array.
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  array<array<string>>|null                           $attrs An array of [attr_name] => value.
	 * @param  \IvoPetkov\HTML5DOMElement|\DOMElement|\Dom\Element $node  An HTML5DOMElement.
	 * @return bool True if the node has all attrs and values or if $attrs is empty.
	 */
	private function check_attrs( $attrs, $node ) {
		// Data blocks are not scripts: browsers do not run them and the CSP does not apply.
		if ( 'script' === strtolower( $node->nodeName ) && ! self::is_script_run( $node ) ) {
			return false;
		}

		if ( is_null( $attrs ) ) {
			return true;
		}

		$check_attrs = true;

		foreach ( $attrs as $attr ) {
			foreach ( $attr as $key => $value ) {
				// The tag asks to exclude HTML tags with this attribute.
				if ( '!' === substr( trim( $value ), 0, 1 ) ) {
					$excluded_value = trim( substr( trim( $value ), 1 ) );
					if ( $node->hasAttribute( $key ) ) {
						// '!*' excludes the tags that have the attribute, whatever its value.
						if ( '*' === $excluded_value || self::attribute_has_value( strval( $node->getAttribute( $key ) ), $key, $excluded_value ) ) {
							$check_attrs = false;
						}
					}
				} elseif ( ! $node->hasAttribute( $key ) ) {
						$check_attrs = false;
				} elseif ( '*' !== $value && ! self::attribute_has_value( strval( $node->getAttribute( $key ) ), $key, $value ) ) {
						$check_attrs = false;
				}
			}
		}

		return $check_attrs;
	}

	/**
	 * Insert tag content in database
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  Nunil_HTML_Tag $tag a NUNIL\HTML_Tag object.
	 * @return void
	 */
	private function put_tags_in_database( $tag ): void {
		$nodelist  = $this->matches;
		$processed = $this->processed[ $tag->get_directive() ] ?? array();

		$node_index = 0;

		foreach ( $nodelist as $node ) {
			// Forcing array key as a string.
			$node_key        = 'key_' . sprintf( '%d', $node_index );
			$index_processed = array_key_exists( $node_key, $processed );

			if ( ! $index_processed && ( $node instanceof \DOMElement || $node instanceof \Dom\Element ) ) {
				$inline = false;

				if ( $this->check_attrs( $tag->get_neededattrs(), $node ) ) {
					$stored_attrs = $tag->get_storedattrs();
					$directive    = $tag->get_directive();
					$tagname      = $tag->get_name();

					if ( ! $tag->has_childs() && is_array( $stored_attrs ) ) { // Tag hasn't childs.
						foreach ( $stored_attrs as $stored_attr ) {
							if ( $node->hasAttribute( $stored_attr ) ) {
								$srcs = $this->get_urls_from_attribute( $stored_attr, strval( $node->getAttribute( $stored_attr ) ) );
								foreach ( $srcs as $src_attrib ) {
									$this->insert_external_tag_in_db( $directive, $tagname, $src_attrib );
									$processed[ $node_key ] = true;
								}
							} elseif ( $tag->capture_inline() ) {
									$inline = true;
							}
						}
					} else { // Tag HAS childs.
						$children_tags = $tag->get_childs();
						if ( is_array( $children_tags ) && is_array( $stored_attrs ) ) {
							foreach ( $children_tags as $child_tag ) {
								$child_nodes = $node->getElementsByTagName( $child_tag );
								foreach ( $stored_attrs as $stored_attr ) {
									foreach ( $child_nodes as $child_node ) {
										if ( $child_node->hasAttribute( $stored_attr ) ) {
											$srcs = $this->get_urls_from_attribute( $stored_attr, strval( $child_node->getAttribute( $stored_attr ) ) );
											foreach ( $srcs as $src_attrib ) {
												$this->insert_external_tag_in_db( $directive, $tagname, $src_attrib );
												$processed[ $node_key ] = true;
											}
										}
									}
								}
							}
						}
					}
				}

				if ( $inline ) {
					$directive = $tag->get_directive();
					$tagname   = $tag->get_name();

					$content = strval( $node->textContent );
					$content = $this->clean_text_content( $content );

					if ( '' !== $content ) {
						$this->insert_inline_content_in_db( $directive, $tagname, $content );

						$processed[ $node_key ] = true;
					}
				}
			}
			++$node_index;
		}
		$this->processed[ $tag->get_directive() ] = $processed;
		Utils::set_last_modified( 'external_scripts' );
		Utils::set_last_modified( 'inline_scripts' );
	}

	/**
	 * Clean textContent from HTML5DOMDocument adds
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $text Output of $Node->textContent.
	 * @return string
	 */
	public function clean_text_content( $text ) {
		/**
		 * Remove code as in HTML5DOMDocument->saveHTML()
		 * https://github.com/ivopetkov/html5-dom-document-php/blob/5a6bcb7c5399be1a5e589ae7daa3759c3b58bd6f/src/HTML5DOMDocument.php#L370
		 */
		if ( strpos( $text, 'html5-dom-document-internal-entity' ) !== false ) {
				$text = preg_replace( '/html5-dom-document-internal-entity1-(.*?)-end/', '&$1;', $text );
			if ( ! is_null( $text ) ) {
				$text = preg_replace( '/html5-dom-document-internal-entity2-(.*?)-end/', '&#$1;', $text );
			}
		}

		$code_to_remove = array(
			'html5-dom-document-internal-content',
			'<meta data-html5-dom-document-internal-attribute="charset-meta" http-equiv="content-type" content="text/html; charset=utf-8">',
			'</area>',
			'</base>',
			'</br>',
			'</col>',
			'</command>',
			'</embed>',
			'</hr>',
			'</img>',
			'</input>',
			'</keygen>',
			'</link>',
			'</meta>',
			'</param>',
			'</source>',
			'</track>',
			'</wbr>',
			'<![CDATA[-html5-dom-document-internal-cdata',
			'-html5-dom-document-internal-cdata]]>',
			'-html5-dom-document-internal-cdata-endtagfix',
		);
		if ( ! is_null( $text ) ) {
			$text = str_replace( $code_to_remove, '', $text );
		}
		if ( is_null( $text ) ) {
			$text = '';
		}
		return $text;
	}

	/**
	 * Insert inline references in database
	 *
	 * @since  1.0.0
	 * @access protected
	 * @param  string $directive The -src CSP directive.
	 * @param  string $tagname   The HTML tag name.
	 * @param  string $content   The content of the html tag.
	 * @param  bool   $sticky    True if the script is sticky to the pages;
	 *                           sticky (whitelisted) scripts will always
	 *                           be inserted in CSP for the page.
	 * @param  string $page_url  The URL to be logged in db.
	 * @return void
	 */
	protected function insert_inline_content_in_db( $directive, $tagname, $content, $sticky = false, $page_url = null ): void {
		if ( 'script' === $tagname || 'style' === $tagname ) {
			$utf8 = true;
		} else {
			$utf8 = false;
		}
		switch ( $this->hash_in_use ) {
			case 'sha256':
				$hash = self::calculate_hash( 'sha256', $content, $utf8 );
				break;
			case 'sha384':
				$hash = self::calculate_hash( 'sha384', $content, $utf8 );
				break;
			case 'sha512':
				$hash = self::calculate_hash( 'sha512', $content, $utf8 );
				break;
			default:
				$hash = self::calculate_hash( 'sha256', $content, $utf8 );
				break;
		}

		if ( $hash ) {
			$inline_script_id = $this->find_inl_id( $tagname, $hash );
		} else {
			$inline_script_id = null;
		}

		if ( is_null( $inline_script_id ) ) { // The script is not in the db.

			// Insert row in inline_scripts.
			$inline_script_id = Nunil_Lib_Db::insert_inl_in_db( $directive, $tagname, $content, $sticky, $utf8 );
			if ( 0 >= $inline_script_id ) {
				// Not inserted (logged by insert_inl_in_db()): no occurrence of a missing row.
				return;
			}
			if ( $hash ) {
				$this->remember_id( 'inline', $tagname . "\0" . $hash, $inline_script_id );
			}

			// Insert row in occurences.
			$this->record_occurrence( $inline_script_id, 'inline_scripts', $page_url, true );
		} else {
			// The script is already in the db: insert its occurrence in the page or update the timestamp.
			$this->record_occurrence( $inline_script_id, 'inline_scripts', $page_url );
		}
	}

	/**
	 * Insert external references in database
	 *
	 * @since  1.0.0
	 * @access protected
	 * @param  string $directive  A string containing the CSP -src directive.
	 * @param  string $tagname    A string containing the HTML tag name.
	 * @param  string $src_attrib The content of src attr.
	 * @param  string $this_page_url (optional): The page where the element has been seen.
	 * @return false|int $external_script_id the ID (as int) of the inserted tag or false if not new tag to insert
	 */
	protected function insert_external_tag_in_db( $directive, $tagname, $src_attrib, $this_page_url = null ) {
		$returned_id = false;

		if ( '' !== $src_attrib ) {
			// A scheme source (data:, blob:) reported by a violation report is stored as it is.
			$is_scheme_source = 1 === preg_match( '/^[a-z][a-z0-9+.-]*:$/i', $src_attrib );
			if ( '\'unsafe-eval\'' !== $src_attrib && ! $is_scheme_source ) {
				try {
					$src_attrib = $this->clean_random_params( $src_attrib );
				} catch ( Nunil_Exception $e ) {
					$e->logexception();
					return $returned_id;
				}

				try {
					$src_attrib = $this->conv_to_absolute_url( $src_attrib );
				} catch ( Nunil_Exception $e ) {
					$e->logexception();
					return $returned_id;
				}
			}

			$external_script_id = $this->find_ext_id( $directive, $tagname, $src_attrib );

			$add_hashes_and_occurences = ! $is_scheme_source && Nunil_Lib_Utils::is_resource_hash_needed( $directive, $tagname );

			/*
			 * The rows of the violation reports (v-capt) get their occurrences, but not their
			 * hashes: the endpoint is public during the capture, and computing them would make the
			 * server download any URL sent in a report. The Hash/Rehash actions compute them.
			 */
			$add_hashes = $add_hashes_and_occurences && 'v-capt' !== $tagname;

			if ( is_null( $external_script_id ) ) { // The script is not in the db.

				// Insert row in external_scripts.
				$external_script_id = Nunil_Lib_Db::insert_ext_in_db( $directive, $tagname, $src_attrib );
				$this->remember_id( 'external', implode( "\0", array( $directive, $tagname, $src_attrib ) ), $external_script_id );

				if ( true === $add_hashes ) {
					$this->insert_hashes_in_db( $external_script_id );
				}

				$returned_id = $external_script_id;

				// Insert row in occurences.
				// since 1.1.3: we need occurences only for hashed content.
				if ( true === $add_hashes_and_occurences ) {
					$this->record_occurrence( $external_script_id, 'external_scripts', $this_page_url, true );
				}
			} elseif ( true === $add_hashes_and_occurences ) {
				// The script is already in the db: insert its occurrence in the page or update the timestamp.
				// since 1.1.3: we need occurences only for hashed content.
				$this->record_occurrence( $external_script_id, 'external_scripts', $this_page_url );
			}
			$this->record_ext_pages( $external_script_id, $this_page_url );
		}

		return $returned_id;
	}

	/**
	 * Records the kind of page (public or admin) where an external resource was seen
	 *
	 * For every row, not only those with occurrences: the suggestions of the base rules tell
	 * where each source was seen. In a capture the pages already recorded are read with one
	 * query, and a row is written only the first time it is seen in a kind of page.
	 *
	 * @since 1.4.0
	 * @param int         $id       The ID of the row.
	 * @param string|null $page_url The page URL; null for the current page.
	 * @return void
	 */
	private function record_ext_pages( $id, $page_url ) {
		if ( 0 >= $id ) {
			return;
		}
		$kind = Nunil_Lib_Db::page_kind( $page_url );
		if ( null === $this->batch ) {
			Nunil_Lib_Db::add_ext_pages( $id, $kind );
			return;
		}
		if ( null === $this->batch['ext_pages'] ) {
			$this->batch['ext_pages'] = Nunil_Lib_Db::get_ext_pages();
		}
		$known = $this->batch['ext_pages'][ $id ] ?? 0;
		if ( 0 === ( $known & $kind ) ) {
			Nunil_Lib_Db::add_ext_pages( $id, $kind );
			$this->batch['ext_pages'][ $id ] = $known | $kind;
		}
	}

	/**
	 * Insert hashes in DB for external resources
	 *
	 * @since 1.1.2
	 * @param int $external_script_id The id of the external resource in db.
	 * @throws Nunil_Exception Error in writing hashes to the db.
	 * @return void
	 */
	protected function insert_hashes_in_db( $external_script_id ): void {
		try {
			$sri = new Nunil_SRI();
			$sri->put_hashes_in_db( $external_script_id, false );
		} catch ( Nunil_Exception $ex ) {
			$ex->logexception();
		}
	}

	/**
	 * Get the URLs in the value of an attribute
	 *
	 * Most attributes hold one URL, srcset holds a list of image candidates (URL and
	 * descriptor, separated by commas) and ping a list of URLs separated by spaces.
	 * javascript: URLs are left out: they run inline code, that is allowed by script-src,
	 * and they are not sources of the directive of the tag (a form with
	 * action="javascript:..." does not need form-action).
	 *
	 * @since  1.3.1
	 * @access protected
	 * @param  string $attr  The name of the attribute.
	 * @param  string $value The value of the attribute.
	 * @return array<string>
	 */
	protected function get_urls_from_attribute( $attr, $value ) {
		switch ( strtolower( $attr ) ) {
			case 'srcset':
				$urls = $this->get_srcs_from_srcset( $value );
				break;
			case 'ping':
				$urls = preg_split( '/[\t\n\f\r ]+/', trim( $value ), -1, PREG_SPLIT_NO_EMPTY );
				$urls = is_array( $urls ) ? $urls : array();
				break;
			default:
				$urls = array( $value );
		}
		return array_values(
			array_filter(
				$urls,
				function ( $url ) {
					return 0 !== stripos( trim( $url ), 'javascript:' );
				}
			)
		);
	}

	/**
	 * Get an array of src from srcset value
	 *
	 * @since  1.0.0
	 * @access protected
	 * @param  string $srcset The string found in srcset value.
	 * @return array<string>
	 */
	protected function get_srcs_from_srcset( $srcset ) {
		$srcs         = array();
		$srcset_lines = array_map( 'trim', explode( ',', $srcset ) );
		foreach ( $srcset_lines as $line ) {
			$items  = array_map( 'trim', explode( ' ', $line ) );
			$srcs[] = $items[0];
		}
		return $srcs;
	}

	/**
	 * Removes some params from URI
	 *
	 * Used to remove random params from URI, before inserting external scripts in DB
	 * or checking for whitelist external script
	 *
	 * @since 1.0.0
	 * @access protected
	 *
	 * @param string $uri_string The original URI.
	 * @throws Nunil_Exception Invalid url exception.
	 * @return string
	 */
	protected function clean_random_params( $uri_string ) {
		$removed_params = array(
			'rand',
			'random',
		);
		try {
			$uri = Uri::createFromString( $uri_string );
		} catch ( UriException $e ) {
			throw new Nunil_Exception( 'Invalid url in DOM: ' . esc_html( $uri_string ) . PHP_EOL . esc_html( $e ), 2001, 2 );
		}

		return UriModifier::removeParams( $uri, ...$removed_params )->__toString();
	}

	/**
	 * Returns the base URL of the document
	 *
	 * As in browsers: the href of the first <base> element with an href attribute,
	 * resolved against the URL of the document, if it is an http(s) URL; otherwise the
	 * URL of the document (the URL of the request). Until 1.3.x the relative URLs were
	 * resolved against home_url( $wp->request ), which drops the trailing slash of the
	 * path (js/a.js in /blog/post/ became /blog/js/a.js) and ignores <base href>.
	 *
	 * @since 1.4.0
	 * @return string
	 */
	protected function get_base_url() {
		if ( is_string( $this->base_url ) ) {
			return $this->base_url;
		}

		$document_url = Utils::get_page_url();
		if ( '' === $document_url ) {
			global $wp;
			$request      = ( $wp instanceof \WP ) ? $wp->request : '';
			$document_url = home_url( add_query_arg( array(), $request ) );
		}
		$this->base_url = $document_url;

		// With PHP_DOM_HTMLDOC the document is null until load_html() loads a page.
		if ( is_object( $this->domdocument ) ) { // @phpstan-ignore function.alreadyNarrowedType
			foreach ( $this->domdocument->getElementsByTagName( 'base' ) as $base ) {
				if ( ! $base->hasAttribute( 'href' ) ) {
					continue;
				}
				$href = trim( $base->getAttribute( 'href' ) );
				try {
					$resolved = Http::createFromBaseUri( $href, $document_url );
					$scheme   = strtolower( (string) $resolved->getScheme() );
					if ( in_array( $scheme, array( 'http', 'https' ), true ) && '' !== (string) $resolved->getHost() ) {
						$this->base_url = $resolved->__toString();
					}
				} catch ( \Throwable $e ) {
					// Invalid base URL: the browsers use the URL of the document.
					unset( $e );
				}
				break;
			}
		}

		/**
		 * Filters the base URL used to resolve the relative URLs found in the page.
		 *
		 * @since 1.4.0
		 * @param string $base_url     The base URL.
		 * @param string $document_url The URL of the document.
		 */
		$this->base_url = Utils::safe_strval( apply_filters( 'no_unsafe_inline_base_url', $this->base_url, $document_url ) );
		return $this->base_url;
	}

	/**
	 * Returns resource url
	 *
	 * Returns the absolute url of the resource
	 *
	 * @since 1.1.1
	 * @access protected
	 *
	 * @param string $src_string The search string.
	 * @param string $base_url The url of the page where links are found.
	 * @throws Nunil_Exception Invalid url exception.
	 * @return string
	 */
	protected function conv_to_absolute_url( $src_string, $base_url = '' ) {
		$current_url = '' === $base_url ? $this->get_base_url() : $base_url;

		$home_url = Uri::createFromString( $current_url );

		try {
			$uri_object = Uri::createFromString( $src_string );
		} catch ( UriException $e ) {
			throw new Nunil_Exception( 'Invalid url in DOM: ' . esc_html( $src_string ) . PHP_EOL . esc_html( $e ), 2002, 2 );
		}

		if ( is_null( $uri_object->getScheme() ) ) {
			$scheme = $home_url->getScheme();
		} else {
			$scheme = $uri_object->getScheme();
		}

		if ( is_null( $uri_object->getHost() ) ) {
			$new_uri_object = Http::createFromBaseUri( $src_string, $current_url );
		}

		if ( ! isset( $new_uri_object ) ) {
			$new_uri_object = Uri::createFromString( $src_string )
			->withScheme( $scheme );
		}
		return $new_uri_object->__toString();
	}
}
