<?php
/**
 * Manipulate DOM
 *
 * Class used to manipulate the DOM including hashes/nonce and creating an inline script.
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

use Beager\Nilsimsa;
use Rubix\ML\Classifiers\Nunil_Knn_Predictor;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Lib_Utils as Utils;
use Rubix\ML\Classifiers\Nunil_Knn_Trainer;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Kernels\Distance\Nunil_Hamming_Distance;
use NUNIL\Nunil_Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with methods used to manipulate the DOM
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Manipulate_DOM extends Nunil_Capture {

	/**
	 * The array of external scripts objects
	 *
	 * @since 1.0.0
	 * @access private
	 * @var array<\stdClass>|null Array of external resources table rows.
	 */
	private $external_rows;

	/**
	 * The array of inline scripts objects
	 *
	 * @since 1.0.0
	 * @access private
	 * @var array<\stdClass>|null Array of inline table rows
	 */
	private $inline_rows;

	/**
	 * The array of event handlers scripts table rows
	 *
	 * @since 1.0.0
	 * @access private
	 * @var array<\stdClass>|null Array of event handlers rows.
	 */
	private $events_rows;

	/**
	 * Maximum distances from the samples of a cluster, by type ('inline', 'event').
	 *
	 * @since 1.3.1
	 * @access private
	 * @var array<string, float>
	 */
	private $cluster_max_distance = array();

	/**
	 * Inline scripts csp mode from user preferences
	 *
	 * @since 1.0.0
	 * @access private
	 * @var string $inline_scripts_mode One of 'nonce', 'sha256', 'sha384', 'sha512'
	 */
	private $inline_scripts_mode;

	/**
	 * Array of managed html tag
	 *
	 * @since 1.0.0
	 * @access private
	 * @var array<\NUNIL\Nunil_HTML_Tag> $managed_tags Array returned by Nunil_Captured_Tags::get_captured_tags()
	 */
	private $managed_tags;

	/**
	 * Array of [src-directive] [hash or nonce] for whitelisted inline scripts
	 *
	 * @since 1.0.0
	 * @access private
	 * @var array<array{directive: string, source: string}> $csp_local_whitelist returned by get method.
	 */
	private $csp_local_whitelist;

	/**
	 * String with manipulated HTML.
	 *
	 * @since 1.0.0
	 * @access private
	 * @var string $manipulated_html HTML returned by get method.
	 */
	private $manipulated_html;

	/**
	 * Event handlers moved from the attributes to the injected script, by token.
	 *
	 * One entry for each distinct handler (same event and same code); the elements
	 * refer to it with the attribute data-nunil-evh.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, array{0: string, 1: string}> Token => array( event, code ).
	 */
	private $evh_handlers = array();

	/**
	 * Tokens of the event handlers, by event and code.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, string>
	 */
	private $evh_tokens = array();

	/**
	 * Random prefix of the tokens of this page, so that markup in the page cannot refer to a handler.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var string
	 */
	private $evh_prefix = '';

	/**
	 * Whether a load or error handler was moved from an element (not <body> or <frameset>).
	 *
	 * These events can happen before the injected script runs: a small script at the start
	 * of <head> records them (see EVH_RECORDER).
	 *
	 * @since 1.4.0
	 * @access private
	 * @var bool
	 */
	private $evh_needs_recorder = false;

	/**
	 * Inline style injected to substitute inline style attributes.
	 * CSP3 browser will not allow inline style= withouth 'unsafe-hashes' source list.
	 *
	 * @since 1.0.0
	 * @access private
	 * @var string $injected_inline_style Style tag injected in the page.
	 */
	private $injected_inline_style;

	/**
	 * Style attributes moved to the injected stylesheet and script, by token.
	 *
	 * One entry for each distinct style; the elements refer to it with the class
	 * nunil-fly-<token> and the attribute data-nunil-ils.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, string> Token => declarations.
	 */
	private $ils_styles = array();

	/**
	 * Tokens of the style attributes, by declarations.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, string>
	 */
	private $ils_tokens = array();

	/**
	 * Random prefix of the tokens of the style attributes of this page.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var string
	 */
	private $ils_prefix = '';

	/**
	 * Classifier used for inline <script>
	 *
	 * @since 1.0.0
	 * @access private
	 * @var \Rubix\ML\Classifiers\KNearestNeighbors|null $inline_scripts_classifier The KNearestNeighbors Classifier for <script>
	 */
	private $inline_scripts_classifier;

	/**
	 * Classifier used for inline <style>
	 *
	 * @since 1.0.0
	 * @access private
	 * @var \Rubix\ML\Classifiers\KNearestNeighbors|null $internal_css_classifier The KNearestNeighbors Classifier for <style>
	 */
	private $internal_css_classifier;

	/**
	 * Classifier used for event handlers' scripts
	 *
	 * @since 1.0.0
	 * @access private
	 * @var \Rubix\ML\Classifiers\KNearestNeighbors|null $event_handlers_classifier The KNearestNeighbors Classifier for event handlers scripts.
	 */
	private $event_handlers_classifier;

	/**
	 * The Trainer used for inline scripts
	 *
	 * @since 1.2.0
	 * @var \Rubix\ML\Classifiers\Nunil_Knn_Trainer
	 */
	private $nunil_trainer_script;

	/**
	 * The Trainer used for inline styles
	 *
	 * @since 1.2.0
	 * @var \Rubix\ML\Classifiers\Nunil_Knn_Trainer
	 */
	private $nunil_trainer_style;

	/**
	 * The Trainer used for event handlers
	 *
	 * @since 1.2.0
	 * @var \Rubix\ML\Classifiers\Nunil_Knn_Trainer
	 */
	private $nunil_trainer_event;

	/**
	 * Nonce used for the page if $inline_scripts_mode is set to 'nonce'
	 *
	 * @since 1.0.0
	 * @access private
	 * @var string $page_nonce The page nonce.
	 */
	private $page_nonce;

	/**
	 * Decisions taken in this request, by content
	 *
	 * The whitelist and the classifiers do not change while the page is manipulated:
	 * a content repeated in the page is hashed and classified once.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, array{hashes: array{sha256: string, sha384: string, sha512: string, in_use: string}, allowed: bool, cluster: string|false, digest: string|null}>
	 */
	private $decisions = array();

	/**
	 * Contents whitelisted by cluster already queued to be added to the database
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, true>
	 */
	private $queued_inserts = array();

	/**
	 * Keys of inline_rows and events_rows, by hash
	 *
	 * Built at the first lookup, for each list and hash algorithm: [list][algo][hash] => keys,
	 * in the order of the list.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, array<string, array<string, array<int|string>>>>
	 */
	private $hash_index = array();

	/**
	 * Indexes of the whitelisted rows by normalized hash: [list][hash] => keys
	 *
	 * Apart from hash_index, whose keys are the algorithms of the rows learned in the page.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, array<string, array<int|string>>>
	 */
	private $normalized_index = array();

	/**
	 * Keys of inline_rows and events_rows, by cluster
	 *
	 * Built at the first lookup, for each list: [list][clustername] => keys, in the order of the list.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, array<string, array<int|string>>>
	 */
	private $cluster_index = array();

	/**
	 * Whether contents whitelisted by cluster count for the next elements of the page
	 *
	 * The value of add_wl_by_cluster_to_db, read at the first use (see learn_in_page()).
	 *
	 * @since 1.4.0
	 * @access private
	 * @var bool|null
	 */
	private $learn_in_page = null;

	/**
	 * Whether the last content whitelisted by cluster is within the radius of a sample of the
	 * database, not only of samples learned in this page
	 *
	 * Set by check_cluster_whitelist(). learn_in_page() learns only the contents within the
	 * radius of the database: in a chain of variants A → B → C, each within the radius of the
	 * previous one, A (allowed by the database) is learned, B (within the radius only of A) is
	 * allowed but not learned, C is rejected. The links saved in the database count from the
	 * next request: one more link for each request. Until this check the limit depended on the
	 * vote of the k nearest neighbours, where the far samples of the database outweighed the
	 * few learned in the page; since only the samples within the radius vote, the whole chain
	 * would be allowed in a single page.
	 *
	 * @since 1.4.0
	 * @access private
	 * @var bool
	 */
	private $cluster_by_database = true;

	/**
	 * Whether the normalized hashes are used (see normalizes_tokens()), read at the first use
	 *
	 * @since 1.4.0
	 * @access private
	 * @var bool|null
	 */
	private $normalize_tokens = null;

	/**
	 * Whether the page has been manipulated
	 *
	 * @since 1.4.0
	 * @var bool
	 */
	private $manipulated = false;

	/**
	 * The active content of the page as parsed, before the manipulation (see checked_output())
	 *
	 * Null when the output is not checked.
	 *
	 * @since 1.4.0
	 * @var array<string, int>|null
	 */
	private $input_signature = null;

	/**
	 * Key of the row of external_rows used for each directive and src_attrib
	 *
	 * See external_row_rank().
	 *
	 * @since 1.4.0
	 * @access private
	 * @var array<string, int|string>|null
	 */
	private $external_index = null;

	/**
	 * The class constructor.
	 *
	 * Set the domdocument attribute.
	 * Set the inl_scripts array.
	 * Set the evh_scripts array.
	 * Set the inline_scripts_mode string.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$plugin_options = \NUNIL\includes\No_Unsafe_Inline::request_options();
		$tools          = (array) get_option( 'no-unsafe-inline-tools' );

		$this->managed_tags = Nunil_Captured_Tags::get_captured_tags();

		// Initialize csp_local_whitelist as empty array.
		$this->csp_local_whitelist = array();

		// Set properties with db results.
		$cache_keys = array( 'inline_rows', 'events_rows', 'external_rows' );
		foreach ( $cache_keys as $cache_key ) {
			$db_rows = Nunil_Knn_Trainer::get_db_rows( $cache_key );
			if ( is_array( $db_rows ) ) {
				$this->$cache_key = $db_rows;
			}
		}

		$this->inline_scripts_mode = Utils::safe_strval( $plugin_options['inline_scripts_mode'] );

		$this->page_nonce = $this->generate_nonce();

		if ( 1 === $plugin_options['script-src_enabled'] ) {
			$this->nunil_trainer_script = new Nunil_Knn_Trainer( 'script' );

			/**
			 * When capturing is enabled with a protection policy enabled or in test, we need NOT to
			 * use cache to avoid not updating clusternames after recluster.
			 */
			if ( 1 === $tools['capture_enabled'] ) {
				$this->inline_scripts_classifier = $this->nunil_trainer_script->get_trained( false );
			} else {
				$this->inline_scripts_classifier = $this->nunil_trainer_script->get_trained();
			}
		}

		if ( 1 === $plugin_options['style-src_enabled'] ) {
			$this->nunil_trainer_style = new Nunil_Knn_Trainer( 'style' );
			if ( 1 === $tools['capture_enabled'] ) {
				$this->internal_css_classifier = $this->nunil_trainer_style->get_trained( false );
			} else {
				$this->internal_css_classifier = $this->nunil_trainer_style->get_trained();
			}
		}

		// Create classifier for event_handlers $event_handlers_classifier (since 1.4.0 also with use_unsafe-hashes: handlers allowed by hash).
		$this->nunil_trainer_event = new Nunil_Knn_Trainer( 'event' );
		if ( 1 === $tools['capture_enabled'] ) {
			$this->event_handlers_classifier = $this->nunil_trainer_event->get_trained( false );
		} else {
			$this->event_handlers_classifier = $this->nunil_trainer_event->get_trained();
		}
	}

	/**
	 * Get the manipulated HTML
	 *
	 * Check if manipulation has been performed and if not, performs it,
	 * then returns the manipulated HTML.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return string|false The manipulated HTML, or false on failure.
	 */
	public function get_manipulated() {
		set_time_limit( 300 );
		$this->manipulate();
		$this->collapse_templates();
		$this->cdata_to_text();
		$html = $this->save_html();
		return $this->checked_output( is_string( $html ) ? $html : '' );
	}

	/**
	 * The HTML of the document
	 *
	 * The DOMDocument built by masterminds/html5 is written by libxml. Up to
	 * libxml 2.14 saveHTML() of a whole document turns every non-ASCII character
	 * into a named entity, even inside script and style, where browsers do not
	 * decode entities: the code would change and its hash would no longer match.
	 * Written node by node, libxml keeps the characters as they are (libxml 2.15
	 * does the same for a whole UTF-8 document: the output is identical).
	 *
	 * @since 1.4.0
	 * @return string|false The HTML, or false on failure.
	 */
	private function save_html() {
		return $this->write_document( $this->domdocument );
	}

	/**
	 * The HTML of a document of the parser in use (see save_html())
	 *
	 * @since 1.4.0
	 * @param \DOMDocument|\Dom\HTMLDocument $document The document.
	 * @return string|false The HTML, or false on failure.
	 */
	private function write_document( $document ) {
		if ( 'MASTERMINDS' !== $this->dommethod || ! $document instanceof \DOMDocument || 'UTF-8' !== strtoupper( Utils::safe_strval( get_option( 'blog_charset' ) ) ) ) {
			return $document->saveHTML();
		}
		$html = '';
		foreach ( $document->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			$part = $node instanceof \DOMDocumentType ? $document->saveXML( $node ) . "\n" : $document->saveHTML( $node );
			if ( false === $part ) {
				return $document->saveHTML();
			}
			$html .= $part;
		}
		return $html . "\n";
	}

	/**
	 * Manipulates the page, once
	 *
	 * Until 1.3.x the manipulation was repeated when the list of local sources was empty.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	private function manipulate(): void {
		if ( $this->manipulated ) {
			return;
		}
		$this->manipulated = true;
		$this->remove_reserved_attributes();
		if ( $this->needs_output_check() ) {
			$this->input_signature = $this->active_signature( $this->domdocument );
		}
		$this->manipulate_inline_scripts();
		$this->manipulate_external_scripts();
		$this->manipulate_srcdoc_frames();
		$this->allow_empty_style();
	}

	/**
	 * Removes from the page the attributes that no-unsafe-inline-fix-style.js turns into styles
	 *
	 * The script writes style="" of the HTML inserted by scripts as data-nunil-style (jQuery
	 * htmlPrefilter) or data-style-nunil-* (HTML setters, document.write()), and the CSS of the
	 * <style> it converts in data-nunil-css / data-nunil-blob-css, and applies them through the
	 * CSSOM, which style-src does not control. It looks for them also in elements that were
	 * already in the page (the parent of insertAdjacentHTML(), the whole document after
	 * document.write()): found in the HTML of the page, they would be applied as inline styles
	 * not allowed by the policy. They never come from WordPress: an injection.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	private function remove_reserved_attributes(): void {
		$source = $this->parsed_source;
		if ( false === stripos( $source, 'data-nunil-style' ) && false === stripos( $source, 'data-style-nunil-' ) && false === stripos( $source, 'nunil-css' ) ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
		$xpath = $this->domdocument instanceof \Dom\HTMLDocument ? new \Dom\XPath( $this->domdocument ) : new \DOMXPath( $this->domdocument );
		$nodes = $xpath->query( "//@*[local-name()='data-nunil-style' or local-name()='data-nunil-css' or local-name()='data-nunil-blob-css' or starts-with(local-name(), 'data-style-nunil-')]" );
		$count = 0;
		foreach ( $nodes ? iterator_to_array( $nodes ) : array() as $attribute ) {
			if ( ( $attribute instanceof \DOMAttr || $attribute instanceof \Dom\Attr ) ) {
				$attribute->ownerElement->removeAttribute( $attribute->nodeName );
				++$count;
			}
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( $count > 0 ) {
			Log::warning(
				sprintf(
					// translators: %d is a number of attributes.
					esc_html__( 'Removed %d attributes reserved to no-unsafe-inline-fix-style.js (data-nunil-style, data-style-nunil-*, data-nunil-css, data-nunil-blob-css) from the page: they are not written by WordPress and would set inline styles not allowed by the policy.', 'no-unsafe-inline' ),
					$count
				)
			);
		}
	}

	/**
	 * Whether the output has to be checked against mutation XSS
	 *
	 * With the parsers in use, the known cases of HTML that is inert in the browser but becomes
	 * active once parsed and written again by the server need MathML (<math>); the CDATA
	 * sections of SVG and MathML are handled by cdata_to_text(). The check costs one more
	 * parsing of the page (10-25% of the time of the plugin): only for the pages with <math>.
	 * Filter no_unsafe_inline_check_output to force it (true) or to skip it (false).
	 *
	 * The page and each srcdoc document are checked on their own.
	 *
	 * @since 1.4.0
	 * @param string|null $source The HTML of the document (null: the page).
	 * @return bool
	 */
	private function needs_output_check( $source = null ) {
		$source = null === $source ? $this->parsed_source : $source;
		$needed = '' !== $source && false !== stripos( $source, '<math' );
		return (bool) apply_filters( 'no_unsafe_inline_check_output', $needed, $this->dommethod );
	}

	/**
	 * The output, or the page as it came if writing the page has made active some content
	 *
	 * Mutation XSS: the tree built by the server is written as HTML, and the browser can build
	 * a different tree from it. With Dom\HTMLDocument (parsing as the browsers) <math><mtext>
	 * <table><mglyph><style><img onerror> becomes an active image when written again (the
	 * <style> moves out of the table). Until 1.3.x such content, inert in the page of
	 * WordPress, could run with the policy of test (report-only) and, with the protection,
	 * become HTML not covered by the policy. HTML5DOMDocument, used until 1.3.x with libxml
	 * 2.13.9 and earlier, had many more such cases (see Nunil_Capture::detect_method()).
	 *
	 * The active content (event handlers, scripts, javascript: URLs, srcdoc, <base>, refresh,
	 * <object>/<embed>) of the output, parsed again by the parser of the page, must be in the
	 * source parsed at first, or added by the plugin (the manipulated tree minus the tree
	 * parsed at first). Otherwise the content that diverges is removed (repaired_output()); if
	 * it cannot be removed, the page goes as it came: inert as it was, without nonces (its
	 * scripts are then blocked by the policy). The error goes in the log.
	 *
	 * @since 1.4.0
	 * @param string $html The manipulated page.
	 * @return string
	 */
	private function checked_output( $html ) {
		if ( null === $this->input_signature ) {
			return $html;
		}
		$divergent = $this->divergent_content( $html, $this->input_signature );
		if ( empty( $divergent ) ) {
			return $html;
		}
		$repaired = $this->repaired_output( $html, $this->input_signature, $divergent );
		if ( null !== $repaired ) {
			Log::error(
				sprintf(
					// translators: %1$s is the name of the HTML parser, %2$s a list of HTML elements and attributes.
					esc_html__( 'The page written by the plugin (%1$s) would contain active content that the browsers do not see in the page generated by WordPress (mutation XSS): that content has been removed from the page. Content: %2$s', 'no-unsafe-inline' ),
					esc_html( $this->dommethod ),
					esc_html( self::divergence_list( $divergent ) )
				)
			);
			return $repaired;
		}
		Log::error(
			sprintf(
				// translators: %1$s is the name of the HTML parser, %2$s a list of HTML elements and attributes.
				esc_html__( 'The page written by the plugin (%1$s) would contain active content that the browsers do not see in the page generated by WordPress (mutation XSS), and it could not be removed: the page has been sent as it was, without nonces. Content: %2$s', 'no-unsafe-inline' ),
				esc_html( $this->dommethod ),
				esc_html( self::divergence_list( $divergent ) )
			)
		);
		return $this->parsed_source;
	}

	/**
	 * The active content of the HTML written from the current document that is neither in the
	 * document parsed at first nor added by the plugin
	 *
	 * @since 1.4.0
	 * @param string             $html  The HTML written from the current document.
	 * @param array<string, int> $input The signature of the document parsed at first.
	 * @return array<string, int>
	 */
	private function divergent_content( $html, $input ) {
		$reference = $this->reference_document( $html );
		if ( null === $reference ) {
			return array();
		}
		$output = $this->active_signature( $reference );
		$added  = self::signature_difference( $this->active_signature( $this->domdocument ), $input );
		return self::signature_difference( self::signature_difference( $output, $input ), $added );
	}

	/**
	 * The HTML without the divergent active content, or null
	 *
	 * During the development of 1.4.0 a divergent output was replaced by the page as it came,
	 * without nonces and integrity: with the policy, the scripts of the page were blocked too
	 * (found with the injection lab of phase 6: one <math> injected removed all the JavaScript
	 * of the page). Now the output is parsed again, the divergent content (event handler
	 * attributes, scripts, javascript: URLs, srcdoc, <base>, refresh, <object>/<embed>) is
	 * removed from that tree, and the tree is written and checked again: if it still diverges,
	 * null.
	 *
	 * @since 1.4.0
	 * @param string             $html      The HTML written from the current document.
	 * @param array<string, int> $input     The signature of the document parsed at first.
	 * @param array<string, int> $divergent The divergent content.
	 * @return string|null
	 */
	private function repaired_output( $html, $input, $divergent ) {
		$reference = $this->reference_document( $html );
		if ( null === $reference ) {
			return null;
		}
		foreach ( $this->active_items( $reference ) as $item ) {
			list( $key, $element, $attribute ) = $item;
			if ( empty( $divergent[ $key ] ) ) {
				continue;
			}
			--$divergent[ $key ];
			if ( null !== $attribute ) {
				$element->removeAttribute( $attribute );
				continue;
			}
			$parent = $element->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( $element instanceof \DOMElement && $parent instanceof \DOMNode ) {
				$parent->removeChild( $element );
			} elseif ( $element instanceof \Dom\Element && $parent instanceof \Dom\Node ) {
				$parent->removeChild( $element );
			}
		}
		$repaired = $this->write_document( $reference );
		if ( ! is_string( $repaired ) || ! empty( $this->divergent_content( $repaired, $input ) ) ) {
			return null;
		}
		return $repaired;
	}

	/**
	 * The first items of a divergence, for the log
	 *
	 * @since 1.4.0
	 * @param array<string, int> $divergent The divergent content.
	 * @return string
	 */
	private static function divergence_list( $divergent ) {
		return implode(
			' | ',
			array_map(
				function ( $item ) {
					return mb_substr( $item, 0, 200 );
				},
				array_slice( array_keys( $divergent ), 0, 5 )
			)
		);
	}

	/**
	 * An HTML document parsed again by the parser of the page
	 *
	 * @since 1.4.0
	 * @param string $html The HTML.
	 * @return \DOMDocument|\Dom\HTMLDocument|null
	 */
	private function reference_document( $html ) {
		try {
			if ( 'PHP_DOM_HTMLDOC' === $this->dommethod ) {
				return \Dom\HTMLDocument::createFromString( $html, LIBXML_COMPACT | LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR );
			}
			$html5 = new \Masterminds\HTML5(
				array(
					'encode_entities' => false,
					'disable_html_ns' => true,
				)
			);
			return $html5->loadHTML( $html );
		} catch ( \Throwable $e ) {
			Log::warning( esc_html( 'Check of the output against mutation XSS not done: ' . $e->getMessage() ) );
			return null;
		}
	}

	/**
	 * The active content of a document
	 *
	 * Event handler attributes, scripts (text or src), javascript: URLs in href, src, action,
	 * formaction, data, srcdoc of the iframes, href of <base>, content of the refresh, data
	 * and src of <object>/<embed>: description, element and attribute (null for the element).
	 *
	 * @since 1.4.0
	 * @param \DOMDocument|\Dom\HTMLDocument $document The document.
	 * @return array<int, array{0: string, 1: \DOMElement|\Dom\Element, 2: string|null}> Description, element and attribute (null: the element).
	 */
	private function active_items( $document ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
		$xpath = $document instanceof \Dom\HTMLDocument ? new \Dom\XPath( $document ) : new \DOMXPath( $document );
		$items = array();
		$add   = function ( $key, $element, $attribute = null ) use ( &$items ) {
			$items[] = array( $key, $element, $attribute );
		};
		$nodes = $xpath->query( "//@*[starts-with(translate(local-name(), 'ON', 'on'), 'on')]" );
		foreach ( $nodes ? $nodes : array() as $attribute ) {
			if ( ! $attribute instanceof \DOMAttr && ! $attribute instanceof \Dom\Attr ) {
				continue;
			}
			// An attribute found by the query always has its element.
			$add( 'on ' . strtolower( strval( $attribute->ownerElement->localName ) ) . ' ' . strtolower( strval( $attribute->nodeName ) ) . '=' . trim( strval( $attribute->value ) ), $attribute->ownerElement, strval( $attribute->nodeName ) );
		}
		$nodes = $xpath->query( "//*[local-name()='script']" );
		foreach ( $nodes ? $nodes : array() as $node ) {
			if ( ( ! $node instanceof \DOMElement && ! $node instanceof \Dom\Element ) || ! self::is_script_run( $node ) ) {
				continue; // Data blocks (JSON-LD, templates...) are not run.
			}
			$text = $node->hasAttribute( 'src' ) ? 'src=' . trim( strval( $node->getAttribute( 'src' ) ) ) : trim( strval( $node->textContent ) );
			$add( 'script ' . $text, $node );
		}
		$nodes = $xpath->query( "//@*[local-name()='href' or local-name()='src' or local-name()='action' or local-name()='formaction' or local-name()='data']" );
		foreach ( $nodes ? $nodes : array() as $attribute ) {
			if ( ! $attribute instanceof \DOMAttr && ! $attribute instanceof \Dom\Attr ) {
				continue;
			}
			$code = self::javascript_url_code( strval( $attribute->value ) );
			if ( null !== $code ) {
				$add( 'url ' . strtolower( strval( $attribute->nodeName ) ) . '=javascript:' . $code, $attribute->ownerElement, strval( $attribute->nodeName ) );
			}
		}
		$checks = array(
			"//*[local-name()='iframe'][@srcdoc]"   => 'srcdoc',
			"//*[local-name()='base'][@href]"       => 'href',
			"//*[local-name()='meta'][@http-equiv]" => 'content',
			"//*[local-name()='object' or local-name()='embed']" => 'data',
		);
		foreach ( $checks as $query => $name ) {
			$nodes = $xpath->query( $query );
			foreach ( $nodes ? $nodes : array() as $node ) {
				if ( ! $node instanceof \DOMElement && ! $node instanceof \Dom\Element ) {
					continue;
				}
				if ( 'content' === $name && 'refresh' !== strtolower( trim( strval( $node->getAttribute( 'http-equiv' ) ) ) ) ) {
					continue;
				}
				$add( strtolower( $node->localName ) . ' ' . trim( strval( $node->getAttribute( $name ) ) ) . ' ' . trim( strval( $node->getAttribute( 'src' ) ) ), $node );
			}
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		return $items;
	}

	/**
	 * The active content of a document, counted by description (see active_items())
	 *
	 * @since 1.4.0
	 * @param \DOMDocument|\Dom\HTMLDocument $document The document.
	 * @return array<string, int> Description of each active content => count.
	 */
	private function active_signature( $document ) {
		$items = array();
		foreach ( $this->active_items( $document ) as $item ) {
			$items[ $item[0] ] = ( $items[ $item[0] ] ?? 0 ) + 1;
		}
		return $items;
	}

	/**
	 * The code that the browsers run for a javascript: URL, or null for any other URL
	 *
	 * As in the URL parser of the browsers: C0 controls and spaces at the start and at the end
	 * are removed, tabs and newlines everywhere; the scheme is read without decoding
	 * (java%73cript: is not a javascript: URL); the code after it is percent-decoded before it
	 * runs. libxml writes the URL attributes percent-encoded ("javascript: x" becomes
	 * "javascript:%20x"): the decoded code is the same.
	 *
	 * @since 1.4.0
	 * @param string $value The value of the attribute.
	 * @return string|null
	 */
	private static function javascript_url_code( $value ) {
		$url = str_replace( array( "\t", "\n", "\r" ), '', trim( $value, "\x00..\x20" ) );
		if ( 0 !== stripos( $url, 'javascript:' ) ) {
			return null;
		}
		return rawurldecode( substr( $url, strlen( 'javascript:' ) ) );
	}

	/**
	 * The counts of a signature that exceed those of another
	 *
	 * @since 1.4.0
	 * @param array<string, int> $a A signature.
	 * @param array<string, int> $b Another signature.
	 * @return array<string, int>
	 */
	private static function signature_difference( $a, $b ) {
		$difference = array();
		foreach ( $a as $item => $count ) {
			$excess = $count - ( $b[ $item ] ?? 0 );
			if ( $excess > 0 ) {
				$difference[ $item ] = $excess;
			}
		}
		return $difference;
	}

	/**
	 * CDATA sections written as text
	 *
	 * The HTML serializer of libxml writes the content of a CDATA section as it is: with
	 * Masterminds, which keeps the CDATA sections of SVG and MathML, <svg><![CDATA[</svg>
	 * <img onerror>]]></svg> became an active image. As text the content is escaped, and the
	 * browser reads the same text.
	 *
	 * @since 1.4.0
	 * @param bool $srcdoc True for a srcdoc document (its source is not parsed_source).
	 * @return void
	 */
	private function cdata_to_text( $srcdoc = false ): void {
		if ( 'MASTERMINDS' !== $this->dommethod || ! $this->domdocument instanceof \DOMDocument ) {
			return;
		}
		if ( ! $srcdoc && false === stripos( $this->parsed_source, '<![CDATA[' ) ) {
			return; // No CDATA section in the page.
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
		$xpath = new \DOMXPath( $this->domdocument );
		$nodes = $xpath->query( '//node()' );
		foreach ( $nodes ? $nodes : array() as $node ) {
			if ( $node instanceof \DOMCdataSection && null !== $node->parentNode ) {
				$node->parentNode->replaceChild( $this->domdocument->createTextNode( $node->data ), $node );
			}
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Get the array used to build CSP
	 *
	 * Check if manipulation has been performed and if not, performs it,
	 * then returns the array containing local sources for script-src and style-src.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return array<array{directive: string, source: string}> The csp_local_whitelist [-src directive] [source].
	 */
	public function get_local_csp() {
		set_time_limit( 300 );
		$this->manipulate();
		return $this->csp_local_whitelist;
	}

	/**
	 * Manipulates inline scripts adding nonce or hash.
	 *
	 * Appending nonce or hash to $csp_local_whitelist-
	 * Manipulated HTML goes in $manipulated_html property.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return void
	 */
	private function manipulate_inline_scripts(): void {
		$plugin_options = \NUNIL\includes\No_Unsafe_Inline::request_options();

		if ( 1 === $plugin_options['script-src_enabled'] ) {
			if ( 'nonce' === $this->inline_scripts_mode ) {
				$this->csp_local_whitelist[] = array(
					'directive' => 'script-src',
					'source'    => 'nonce-' . $this->page_nonce,
				);
			}
			$inline_scripts_node_list = $this->get_inline_scripts();
			if ( $inline_scripts_node_list && 0 < $inline_scripts_node_list->length ) {
				// Allows whitelist inline scripts.
				$this->allow_inline( $inline_scripts_node_list, 'script' );
			}
			if ( 0 === $plugin_options['use_unsafe-hashes'] ) {
				// Creates custom inline javascript for eventhandlers.
				$this->script_clean_unsafe_hashes();
				$this->inject_inline_script();
				// The injected script does not reach the content of the templates (since 1.4.0).
				$this->allow_attributes_by_hash( 'script-src', self::NODES_IN_TEMPLATES );
			} else {
				// If explicitly asked: event handlers left in place and allowed by hash (until 1.3.x only 'unsafe-hashes', without hashes).
				$this->allow_attributes_by_hash( 'script-src', self::NODES_ALL );
			}
		}

		if ( 1 === $plugin_options['style-src_enabled'] ) {
			if ( 'nonce' === $this->inline_scripts_mode ) {
				$this->csp_local_whitelist[] = array(
					'directive' => 'style-src',
					'source'    => 'nonce-' . $this->page_nonce,
				);
			}
			$internal_css_node_list = $this->get_internal_css();
			if ( $internal_css_node_list && 0 < $internal_css_node_list->length ) {
				// Allows whitelist inline styles (internal css).
				$this->allow_inline( $internal_css_node_list, 'style' );
			}
			if ( 0 === $plugin_options['use_unsafe-hashes'] ) {
				// Creates custom internal css for inline styles.
				$this->style_clean_unsafe_hashes();
				$this->inject_inline_style();
				// The injected stylesheet and script do not reach the content of the templates (since 1.4.0).
				$this->allow_attributes_by_hash( 'style-src', self::NODES_IN_TEMPLATES );
			} else {
				// If explicitly asked: style attributes left in place and allowed by hash (until 1.3.x only 'unsafe-hashes', without hashes).
				$this->allow_attributes_by_hash( 'style-src', self::NODES_ALL );
			}
		}
	}

	/**
	 * Manipulate external resources
	 *
	 * Proposed feature for implementing integrity in future SRI specs
	 *
	 * Adds integrity and cross origin attrs,when using SRI.
	 * Appends hashes to $csp_local_whitelist
	 *
	 * @since 1.0.0
	 * @access private
	 * @return void
	 */
	private function manipulate_external_scripts(): void {
		if ( ! is_array( $this->external_rows ) ) {
			return;
		}
		$options = \NUNIL\includes\No_Unsafe_Inline::request_options();
		if (
			'none' !== $options['script-src_mode'] ||
			'none' !== $options['style-src_mode'] ||
			/**
			 * In CSP3 hashes are only allowed for inline script, inline styles and external script
			 * but support for external styles or imgs in the specification has not been announced
			 * https://www.w3.org/TR/CSP3/#external-hash
			 *
			 * 'none' !== $options['img-src_mode'] ||
			 */
			1 === $options['sri_script'] ||
			1 === $options['sri_link']
			) {
			foreach ( $this->managed_tags as $tag ) {
				$node_list = $this->get_external_nodelist( $tag );
				if ( $node_list ) {
					foreach ( $node_list as $node ) {
						if ( $node instanceof \DOMElement || $node instanceof \Dom\Element ) {
							$index = $this->check_external_whitelist( $node, $tag );
							$this->manipulate_external_node( $node, $tag->get_directive(), $index );
						}
					}
				}
			}
		}
		$this->add_dynamic_scripts_integrity( $options );
	}

	/**
	 * Integrity of the whitelisted scripts added by scripts, for no-unsafe-inline-fix-style.js
	 *
	 * In hash mode without 'strict-dynamic' an external script added by a script (not in the
	 * HTML) is allowed only by a host source or by a hash in script-src with its integrity
	 * attribute, which must be set before the insertion. The violation reports record these
	 * scripts as rows with tag v-capt, and their occurrences in the pages; their hashes are
	 * computed only by the Hash/Rehash actions of the administration. For the whitelisted rows
	 * with hashes and with an occurrence in this page, the integrity values go, by URL, in
	 * data-nunil-integrity of the <script> of no-unsafe-inline-fix-style.js (marked by
	 * data-nunil-script-src), which sets them, and the hashes go in script-src.
	 *
	 * Not with nonces (fix-style.js gives them the nonce), not with 'strict-dynamic' (the
	 * scripts added by allowed scripts are allowed), not without SRI for the scripts.
	 *
	 * @since 1.4.0
	 * @param array<mixed> $options The options of the plugin.
	 * @return void
	 */
	private function add_dynamic_scripts_integrity( $options ): void {
		if (
			! is_array( $this->external_rows ) ||
			! isset( $options['script-src_enabled'], $options['script-src_mode'], $options['sri_script'] ) ||
			1 !== $options['script-src_enabled'] ||
			'hash' !== $options['script-src_mode'] ||
			1 !== $options['sri_script'] ||
			( isset( $options['use_strict-dynamic'] ) && 1 === $options['use_strict-dynamic'] )
		) {
			return;
		}
		$algos = array();
		foreach ( array( 'sha256', 'sha384', 'sha512' ) as $algo ) {
			if ( isset( $options[ 'sri_' . $algo ] ) && 1 === $options[ 'sri_' . $algo ] ) {
				$algos[] = $algo;
			}
		}
		$candidates = array();
		foreach ( $this->external_rows as $row ) {
			if ( ! isset( $row->tagname, $row->directive, $row->src_attrib, $row->ID ) || 'v-capt' !== $row->tagname || ( 'script-src' !== $row->directive && 'script-src-elem' !== $row->directive ) ) {
				continue;
			}
			$hashes = array();
			foreach ( $algos as $algo ) {
				if ( isset( $row->$algo ) && is_string( $row->$algo ) && '' !== $row->$algo ) {
					$hashes[] = $algo . '-' . $row->$algo;
				}
			}
			$src = Utils::safe_strval( $row->src_attrib );
			if ( ! empty( $hashes ) && '' !== $src && $this->api_support_integrity( $src ) ) {
				$candidates[ intval( $row->ID ) ] = array( $src, $hashes );
			}
		}
		if ( empty( $candidates ) ) {
			return; // No query for the occurrences.
		}
		$script = null;
		foreach ( $this->domdocument->getElementsByTagName( 'script' ) as $element ) {
			if ( $element->hasAttribute( 'data-nunil-script-src' ) ) {
				$script = $element;
				break;
			}
		}
		if ( null === $script ) {
			return;
		}
		$occurrences = DB::get_occ_ids_for_page( Utils::get_page_url() );
		$map         = array();
		foreach ( $candidates as $id => $candidate ) {
			if ( ! isset( $occurrences[ 'external_scripts' . "\0" . $id ] ) || isset( $map[ $candidate[0] ] ) ) {
				continue;
			}
			$map[ $candidate[0] ] = implode( ' ', $candidate[1] );
			foreach ( $candidate[1] as $hash ) {
				$local_wl = array(
					'directive' => 'script-src',
					'source'    => $hash,
				);
				if ( ! in_array( $local_wl, $this->csp_local_whitelist, true ) ) {
					$this->csp_local_whitelist[] = $local_wl;
				}
			}
		}
		if ( ! empty( $map ) ) {
			$script->setAttribute( 'data-nunil-integrity', (string) wp_json_encode( $map, JSON_UNESCAPED_SLASHES ) );
		}
	}

	/**
	 * Allow an inline script or style
	 *
	 * @since 1.0.0
	 * @access private
	 * @param \DOMNodeList<\DOMNameSpaceNode|\DOMNode>|\Dom\NodeList<\Dom\Node> $inline_list The DOMNodeList.
	 * @param string                                                            $tagname One of script or style.
	 * @retunr void
	 */
	private function allow_inline( $inline_list, $tagname ): void {
		if ( 0 < $inline_list->length ) {
			$directive = $tagname . '-src';
			foreach ( $inline_list as $node ) {
				if ( ! $node instanceof \DOMElement && ! $node instanceof \Dom\Element ) {
					continue;
				}
				$content  = strval( $node->textContent );
				$decision = $this->decide( $content, $tagname, null, true );
				if ( ! $decision['allowed'] ) {
					continue;
				}
				$this->allow_whitelisted( $node, $decision['hashes'], $directive );

				if ( false !== $decision['cluster'] && is_string( $decision['digest'] ) ) {
					$hashes         = $decision['hashes'];
					$lsh_hex_digest = $decision['digest'];
					$wl_cluster     = $decision['cluster'];
					$trainer        = 'script' === $tagname ? $this->nunil_trainer_script : $this->nunil_trainer_style;
					$this->queue_cluster_insert(
						'inline' . "\0" . $tagname . "\0" . $content,
						function () use ( $tagname, $content, $hashes, $lsh_hex_digest, $wl_cluster ) {
							$this->insert_new_inline_in_db( $tagname, $content, $hashes, $lsh_hex_digest, $wl_cluster );
						},
						$trainer,
						$lsh_hex_digest,
						$wl_cluster
					);
				}
			}
		}
	}

	/**
	 * Decides whether a content is whitelisted, once for each distinct content in the page
	 *
	 * A content is allowed if its hash is whitelisted or, otherwise, if it is classified in a
	 * whitelisted cluster within the radius used to build the clusters.
	 *
	 * @since 1.4.0
	 * @access private
	 * @param string      $content The content (script, style, event handler or style attribute).
	 * @param string      $tagname The tagname.
	 * @param string|null $event The event handler attribute, null if the content is not an event handler.
	 * @param bool        $utf8 Convert (true) the string to UTF8, before calculating hash.
	 * @return array{hashes: array{sha256: string, sha384: string, sha512: string, in_use: string}, allowed: bool, cluster: string|false, digest: string|null}
	 */
	private function decide( $content, $tagname, $event, $utf8 ) {
		$key = $tagname . "\0" . strval( $event ) . "\0" . ( $utf8 ? '1' : '0' ) . "\0" . $content;
		if ( isset( $this->decisions[ $key ] ) ) {
			return $this->decisions[ $key ];
		}

		$hashes = $this->get_hashes( $content, $utf8 );
		if ( false !== $this->check_single_whitelist( $hashes, $tagname, $event )
			|| $this->check_normalized_whitelist( $content, $utf8, $tagname, $event ) ) {
			// A variant whitelisted by its normalized hash is not added to the database.
			$decision = array(
				'hashes'  => $hashes,
				'allowed' => true,
				'cluster' => false,
				'digest'  => null,
			);
		} else {
			$lsh            = new Nilsimsa( $content );
			$lsh_hex_digest = $lsh->hexDigest();
			$wl_cluster     = $this->check_cluster_whitelist( $lsh_hex_digest, $tagname, $event );
			$decision       = array(
				'hashes'  => $hashes,
				'allowed' => ( false !== $wl_cluster ),
				'cluster' => $wl_cluster,
				'digest'  => $lsh_hex_digest,
			);
			// Only one level in the page: a content allowed by a sample learned in the page is not learned.
			if ( false !== $wl_cluster && $this->cluster_by_database ) {
				$this->learn_in_page( $tagname, $event, $hashes, $lsh_hex_digest, $wl_cluster );
			}
		}
		$this->decisions[ $key ] = $decision;
		return $decision;
	}

	/**
	 * Adds a content whitelisted by cluster to the classifier and the rows used in this page
	 *
	 * Only if add_wl_by_cluster_to_db is enabled. The content is going to be added to the
	 * database and to the persistent model after the page is sent (queue_cluster_insert()),
	 * so it counts from the next request; here it is added at once to the classifier used to
	 * predict (partial()) and to the rows used to check the hash and the radius, so that it
	 * counts also for the next elements of the same page: a chain of variants A → B → C, each
	 * within the radius of the previous one, is whitelisted at the first visit instead of in
	 * more visits. The decisions already taken that rejected a content are forgotten, because
	 * the new sample can bring that content within the radius; the result still depends on the
	 * order of the elements in the page (A before B allows B, B before A does not).
	 *
	 * @since 1.4.0
	 * @access private
	 * @param string                                                                $tagname The tagname.
	 * @param string|null                                                           $event The event handler attribute, null if not an event handler.
	 * @param array{sha256: string, sha384: string, sha512: string, in_use: string} $hashes The hashes of the content.
	 * @param string                                                                $digest The Nilsimsa digest of the content.
	 * @param string                                                                $cluster The cluster where the content has been classified.
	 * @return void
	 */
	private function learn_in_page( $tagname, $event, $hashes, $digest, $cluster ): void {
		if ( null === $this->learn_in_page ) {
			$options             = \NUNIL\includes\No_Unsafe_Inline::request_options();
			$this->learn_in_page = ( isset( $options['add_wl_by_cluster_to_db'] ) && 1 === $options['add_wl_by_cluster_to_db'] );
		}
		if ( ! $this->learn_in_page ) {
			return;
		}

		if ( null !== $event ) {
			$list_name  = 'events_rows';
			$classifier = $this->event_handlers_classifier;
			$label      = $event . '#' . $cluster;
			$row        = (object) array(
				'event_attribute' => $event,
				'tagname'         => $tagname,
				'tagid'           => '',
			);
		} else {
			$list_name  = 'inline_rows';
			$classifier = 'script' === $tagname ? $this->inline_scripts_classifier : $this->internal_css_classifier;
			$label      = $cluster;
			$row        = (object) array(
				'tagname'   => $tagname,
				'directive' => 'script' === $tagname ? 'script-src' : 'style-src',
			);
		}
		$row->sha256          = $hashes['sha256'];
		$row->sha384          = $hashes['sha384'];
		$row->sha512          = $hashes['sha512'];
		$row->nilsimsa        = $digest;
		$row->clustername     = $cluster;
		$row->whitelist       = '1';
		$row->learned_in_page = true;

		if ( isset( $classifier ) ) {
			try {
				$classifier->partial( new Labeled( array( array( $digest ) ), array( $label ) ) );
				Nunil_Knn_Predictor::forget( $classifier );
			} catch ( \Throwable $e ) {
				Log::debug( esc_html__( 'The classifier of the page could not learn a new sample: ', 'no-unsafe-inline' ) . esc_html( $e->getMessage() ) );
				return;
			}
		}

		$list   = is_array( $this->$list_name ) ? $this->$list_name : array();
		$list[] = $row;
		end( $list );
		$index            = intval( key( $list ) );
		$this->$list_name = $list;

		// The indexes, if already built, get the new row.
		if ( isset( $this->hash_index[ $list_name ] ) ) {
			foreach ( array_keys( $this->hash_index[ $list_name ] ) as $algo ) {
				$this->hash_index[ $list_name ][ $algo ][ $row->$algo ][] = $index;
			}
		}
		if ( isset( $this->cluster_index[ $list_name ] ) ) {
			$this->cluster_index[ $list_name ][ $cluster ][] = $index;
		}

		foreach ( $this->decisions as $key => $decision ) {
			if ( ! $decision['allowed'] ) {
				unset( $this->decisions[ $key ] );
			}
		}

		Log::debug(
			sprintf(
				// translators: %1$s is a hash, %2$s is the name of a cluster.
				esc_html__( 'Content %1$s whitelisted by classification in cluster %2$s: used for the next elements of the page.', 'no-unsafe-inline' ),
				esc_html( $hashes['in_use'] . '-' . $hashes[ $hashes['in_use'] ] ),
				esc_html( $cluster )
			)
		);
	}

	/**
	 * Queues the insertion in the database of a content whitelisted by cluster
	 *
	 * Only if add_wl_by_cluster_to_db is enabled, and once for each row of the database:
	 * the same content repeated in the page is inserted once.
	 * The jobs run after the page is sent (Fibers); without Fibers they run immediately.
	 *
	 * @since 1.4.0
	 * @access private
	 * @param string                                  $key Identifies the row of the database.
	 * @param callable():void                         $insert Inserts the content in the database.
	 * @param \Rubix\ML\Classifiers\Nunil_Knn_Trainer $trainer The trainer of the model to update.
	 * @param string                                  $lsh_hex_digest Nilsimsa digest of the content.
	 * @param string                                  $wl_cluster The predicted cluster.
	 * @return void
	 */
	private function queue_cluster_insert( $key, $insert, $trainer, $lsh_hex_digest, $wl_cluster ): void {
		$options = \NUNIL\includes\No_Unsafe_Inline::request_options();
		if ( 1 !== $options['add_wl_by_cluster_to_db'] || isset( $this->queued_inserts[ $key ] ) ) {
			return;
		}
		$this->queued_inserts[ $key ] = true;

		if ( class_exists( '\\Fiber' ) ) {
			global $nunil_fibers;
			$nunil_fibers[] = new \Fiber( $insert );
			$nunil_fibers[] = new \Fiber(
				function () use ( $trainer, $lsh_hex_digest, $wl_cluster ) {
					$trainer->update( $lsh_hex_digest, $wl_cluster );
				}
			);
		} else {
			$insert();
			$trainer->update( $lsh_hex_digest, $wl_cluster );
		}
	}

	/**
	 * Select all script elements without src attribute that browsers run (not data blocks)
	 *
	 * @since 1.0.0
	 * @access private
	 * @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode>|\Dom\NodeList<\Dom\Node>|false
	 */
	private function get_inline_scripts() {
		if ( $this->domdocument instanceof \Dom\HTMLDocument ) {
			/*
			 * Elements are in namespaces: by local name, so that <script> inside <svg> is
			 * found too, as with the other parsers (until 1.3.x: xhtml:script, HTML only).
			 */
			$x            = new \Dom\XPath( $this->domdocument );
			$x_path_query = "//*[local-name()='script' and not(@src) and " . self::xpath_script_run_condition() . ']';
		} else {
			$x            = new \DOMXPath( $this->domdocument );
			$x_path_query = '//script[not(@src) and ' . self::xpath_script_run_condition() . ']';
		}
		$nodelist = $x->query( $x_path_query );
		return $nodelist;
	}

	/**
	 * Select all <style> tags (internal CSS)
	 *
	 * @since 1.0.0
	 * @access private
	 * @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode>|\Dom\NodeList<\Dom\Node>|false
	 */
	private function get_internal_css() {
		if ( $this->domdocument instanceof \Dom\HTMLDocument ) {
			// By local name: also <style> inside <svg> (until 1.3.x: xhtml:style, HTML only).
			$x            = new \Dom\XPath( $this->domdocument );
			$x_path_query = "//*[local-name()='style' and not(@src)]";
		} else {
			$x            = new \DOMXPath( $this->domdocument );
			$x_path_query = '//style[not(@src)]';
		}
		$nodelist = $x->query( $x_path_query );
		return $nodelist;
	}

	/**
	 * Select all nodes matching a tag
	 *
	 * @since 1.0.0
	 * @access private
	 * @param \NUNIL\Nunil_HTML_Tag $tag The NUNIL html tag to parse.
	 * @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode>|\Dom\NodeList<\Dom\Node>|false
	 */
	private function get_external_nodelist( $tag ) {
		$xhtml_ns = false;
		if ( $this->domdocument instanceof \Dom\HTMLDocument ) {
			$x        = new \Dom\XPath( $this->domdocument );
			$xhtml_ns = true;
		} else {
			$x = new \DOMXPath( $this->domdocument );
		}
		$x_path_query = $this->build_xpath_query( $tag, $xhtml_ns );

		return $x->query( $x_path_query );
	}

	/**
	 * Builds XPath query to get all nodes matching a Nunil_HTML_Tag.
	 *
	 * @since 1.0.0
	 * @access public
	 * @param \NUNIL\Nunil_HTML_Tag $tag The NUNIL html tag to parse.
	 * @param bool                  $xhtml_ns If the document puts the elements in namespaces
	 *                                        (Dom\HTMLDocument): match them by local name, in
	 *                                        every namespace (until 1.3.x: xhtml: prefix).
	 * @return string
	 */
	public function build_xpath_query( $tag, $xhtml_ns = false ) {
		if ( true === $xhtml_ns ) {
			$x_path_query = "//*[local-name()='" . $tag->get_name() . "']";
		} else {
			$x_path_query = '//' . $tag->get_name();
		}

		$storedattrs = $tag->get_storedattrs();

		$query_attrs = array();
		$stored      = array();

		if ( ! $tag->has_childs() && ! is_null( $storedattrs ) ) {
			foreach ( $storedattrs as $storedattr ) {
				$stored[] = '@' . $storedattr;
			}
			$len          = count( $stored );
			$stored_attrs = '';
			for ( $i = 0; $i < $len; $i++ ) {
				$stored_attrs = $stored_attrs . ' or ' . $stored[ $i ];
			}
			$stored_attrs = '(' . substr( $stored_attrs, 4 ) . ')';

			if ( ! is_null( $tag->get_neededattrs() ) ) {
				foreach ( $tag->get_neededattrs() as $needed_attr ) {
					foreach ( $needed_attr as $attr => $value ) {
						if ( '!' === substr( trim( $value ), 0, 1 ) ) {
							$query_attrs[] = self::xpath_attribute_condition( $attr, Utils::safe_strval( preg_replace( '/\s*\!\s*/', '', $value, 1 ) ), true );
						} else {
							$query_attrs[] = self::xpath_attribute_condition( $attr, $value );
						}
					}
				}
			}
			if ( 'script' === strtolower( $tag->get_name() ) ) {
				$query_attrs[] = self::xpath_script_run_condition();
			}
			$attrlen = count( $query_attrs );
			$attrs   = '';
			for ( $i = 0; $i < $attrlen; $i++ ) {
				$attrs = $attrs . ' and ' . $query_attrs[ $i ];
			}

			$attrs = substr( $attrs, 5 );
			if ( ! empty( $attrs ) ) {
				$x_path_query = $x_path_query . '[' . $stored_attrs . ' and ' . $attrs . ']';
			} else {
				$x_path_query = $x_path_query . '[' . $stored_attrs . ']';
			}
		} else {
			$tmp_subquery = '';
			$childs       = $tag->get_childs();
			if ( is_array( $childs ) && ! is_null( $storedattrs ) ) {
				foreach ( $childs as $child ) {
					$query_attrs     = array();
					$x_path_subquery = './/' . $child;

					foreach ( $storedattrs as $storedattr ) {
						$query_attrs[] = '@' . $storedattr;
					}
					$len          = count( $query_attrs );
					$stored_attrs = '';
					for ( $i = 0; $i < $len; $i++ ) {
						$stored_attrs = $stored_attrs . ' or ' . $query_attrs[ $i ];
					}
					$stored_attrs = '(' . substr( $stored_attrs, 4 ) . ')';
					$query_attrs  = array();

					if ( ! is_null( $tag->get_neededattrs() ) ) {
						foreach ( $tag->get_neededattrs() as $needed_attr ) {
							foreach ( $needed_attr as $attr => $value ) {
								if ( '!' === substr( trim( $value ), 0, 1 ) ) {
									$query_attrs[] = self::xpath_attribute_condition( $attr, Utils::safe_strval( preg_replace( '/\s*\!\s*/', '', $value, 1 ) ), true );
								} else {
									$query_attrs[] = self::xpath_attribute_condition( $attr, $value );
								}
							}
						}
					}
					$attrlen = count( $query_attrs );
					$attrs   = '';
					for ( $i = 0; $i < $attrlen; $i++ ) {
						$attrs = $attrs . ' and ' . $query_attrs[ $i ];
					}

					$attrs = substr( $attrs, 5 );

					if ( ! empty( $attrs ) ) {
						$x_path_subquery = $x_path_subquery . '[' . $stored_attrs . ' and ' . $attrs . ']';
					} else {
						$x_path_subquery = $x_path_subquery . '[' . $stored_attrs . ']';
					}
					$tmp_subquery = $tmp_subquery . ' or ' . $x_path_subquery;
				}
				$tmp_subquery = substr( $tmp_subquery, 4 );
				if ( ! empty( $tmp_subquery ) ) {
					$x_path_query = $x_path_query . '[' . $tmp_subquery . ']';
				}
			}
		}
		return $x_path_query;
	}

	/**
	 * Generates a random nonce
	 *
	 * The value is used for the page nonce and for the ids and classes added to the DOM.
	 *
	 * @since 1.0.0
	 * @access private
	 * @return string
	 */
	private function generate_nonce() {
		$bytes = random_bytes( 32 );

		/**
		 * Filters the random values generated by the plugin.
		 *
		 * Internal: it is used by the tests and by the benchmarks to make the output reproducible.
		 * Every call has to return a different value: never return a constant or predictable value
		 * on a production site, because the page nonce would become guessable.
		 *
		 * @since 1.3.1
		 * @param string $nonce The random value (64 hexadecimal characters).
		 */
		return Utils::safe_strval( apply_filters( 'no_unsafe_inline_generate_nonce', bin2hex( $bytes ) ) );
	}

	/**
	 * Check if the sources of a node are in the external whitelist
	 *
	 * Only the sources of the tag that selected the node, and only the rows of its
	 * directive: until 1.3.x the node was checked with every tag of the same name and
	 * against the rows of every directive, so a URL whitelisted for img-src (or connect-src,
	 * form-action…) gave the nonce and integrity to a <script> with the same URL.
	 *
	 * @access private
	 * @param \DOMElement|\Dom\Element $node The selected DOMNode.
	 * @param \NUNIL\Nunil_HTML_Tag    $tag  The managed tag that selected the node.
	 * @return array<int|false> An array where each element is the index of external_rows array if resource is whitelisted, false if not.
	 */
	private function check_external_whitelist( $node, $tag ) {
		$stored_attrs = $tag->get_storedattrs();
		if ( is_null( $stored_attrs ) ) {
			return array( false );
		}
		$directive  = $tag->get_directive();
		$tag_childs = $tag->get_childs();
		if ( is_null( $tag_childs ) ) {
			$nodes = array( $node );
		} else {
			$nodes = array();
			foreach ( $tag_childs as $tag_child ) {
				foreach ( $node->getElementsByTagName( $tag_child ) as $child_node ) {
					$nodes[] = $child_node;
				}
			}
		}

		$int_result = array();
		foreach ( $stored_attrs as $stored_attr ) {
			foreach ( $nodes as $checked_node ) {
				if ( ! $checked_node->hasAttribute( $stored_attr ) ) {
					continue;
				}
				$srcs = $this->get_urls_from_attribute( $stored_attr, strval( $checked_node->getAttribute( $stored_attr ) ) );
				foreach ( $srcs as $single_src ) {
					$res = $this->check_res_wl( $single_src, $directive );
					if ( false !== $res && ! in_array( $res, $int_result, true ) ) {
						$int_result[] = intval( $res );
					}
				}
			}
		}
		return $int_result;
	}

	/**
	 * Rank of a whitelisted row of the external sources with the same directive and URL
	 *
	 * The same URL can have a row captured in the pages (tag script, link…) and one added by
	 * the violation reports (tag v-capt, without hashes). Until 1.4.0 the index kept the first
	 * row read from the database, in no given order: with the v-capt row the <script> of the
	 * page got no integrity and, in hash mode, its hashes were not in the policy. A row
	 * captured in the pages comes before a v-capt row, a row with hashes before one without;
	 * with the same rank the first row is kept.
	 *
	 * @since 1.4.0
	 * @param object $row A row of external_rows.
	 * @return int
	 */
	private static function external_row_rank( $row ): int {
		$rank = ( isset( $row->tagname ) && 'v-capt' === $row->tagname ) ? 0 : 2;
		foreach ( array( 'sha256', 'sha384', 'sha512' ) as $algo ) {
			if ( isset( $row->$algo ) && is_string( $row->$algo ) && '' !== $row->$algo ) {
				return $rank + 1;
			}
		}
		return $rank;
	}

	/**
	 * Check if a resource is in external whitelist for a directive
	 *
	 * @since 1.0.0
	 * @since 1.4.0 Only the rows of the directive.
	 * @access private
	 * @param string $src_attrib The resource URI as registered in external_scripts table.
	 * @param string $directive  The -src directive of the tag.
	 * @return int|false
	 */
	private function check_res_wl( $src_attrib, $directive ) {
		$ext_wlist = $this->external_rows;
		if ( ! is_array( $ext_wlist ) ) {
			return false; // BL: no external whitelist present.
		} elseif ( 0 < count( $ext_wlist ) ) {
			try {
				$src_attrib = $this->clean_random_params( $src_attrib );
			} catch ( Nunil_Exception $e ) {
				$e->logexception();
				return false;
			}

			try {
				$src_attrib = $this->conv_to_absolute_url( $src_attrib );
			} catch ( Nunil_Exception $e ) {
				$e->logexception();
				return false;
			}

			if ( is_null( $this->external_index ) ) {
				$this->external_index = array();
				foreach ( $ext_wlist as $index => $obj ) {
					if ( ! is_string( $obj->src_attrib ) || ! isset( $obj->directive ) || ! is_string( $obj->directive ) ) {
						continue;
					}
					$key = $obj->directive . "\0" . $obj->src_attrib;
					if ( ! isset( $this->external_index[ $key ] ) || self::external_row_rank( $obj ) > self::external_row_rank( $ext_wlist[ $this->external_index[ $key ] ] ) ) {
						$this->external_index[ $key ] = $index;
					}
				}
			}
			$key = $directive . "\0" . $src_attrib;
			if ( isset( $this->external_index[ $key ] ) ) {
				$index = $this->external_index[ $key ];
				if ( '1' === $ext_wlist[ $index ]->whitelist ) {
					return (int) $index; // WL.
				} else {
					return false; // BL.
				}
			}
		}
		return false;
	}


	/**
	 * Insert WL external sources in queue for CSP
	 * Adds SRI attributes to whitelisted nodes with script or link tagname.
	 *
	 * @since 1.0.0
	 * @access private
	 * @param \DOMElement|\Dom\Element   $node The DOMNode passed by reference.
	 * @param string                     $directive The -src directive.
	 * @param int|false|array<int|false> $input_index The index of the whitelisted source in $this->external_rows array.
	 * @return void
	 */
	private function manipulate_external_node( &$node, $directive, $input_index = null ): void {
		$options = \NUNIL\includes\No_Unsafe_Inline::request_options();
		$use256  = ( 1 === $options['sri_sha256'] ) ? true : false;
		$use384  = ( 1 === $options['sri_sha384'] ) ? true : false;
		$use512  = ( 1 === $options['sri_sha512'] ) ? true : false;

		if (
			/**
			 * In CSP3 hashes are only allowed for inline script, inline styles and external script
			 * but support for external styles or imgs in the specification has not been announced
			 * https://www.w3.org/TR/CSP3/#external-hash
			 * ( 'hash' === $options['script-src_mode'] && 'script-src' === $directive ) ||
			 * ( 'hash' === $options['img-src_mode'] && 'img-src' === $directive )
			 */
			( 'hash' === $options['script-src_mode'] && 'script-src' === $directive ) ||
			( 'hash' === $options['script-src_mode'] && 'script-src-elem' === $directive )
		) {
			$add_hashes = true;
		} else {
			$add_hashes = false;
		}

		if (
			( 'nonce' === $options['script-src_mode'] && 'script-src' === $directive && 'script' === strtolower( $node->nodeName ) ) ||
			( 'nonce' === $options['script-src_mode'] && 'script-src-elem' === $directive && 'script' === strtolower( $node->nodeName ) ) ||
			( 'nonce' === $options['style-src_mode'] && 'style-src' === $directive && 'link' === strtolower( $node->nodeName ) ) ||
			( 'nonce' === $options['style-src_mode'] && 'style-src-elem' === $directive && 'link' === strtolower( $node->nodeName ) )
		) {
			$add_nonce = true;
		} else {
			$add_nonce = false;
		}

		if ( ! is_null( $input_index ) ) { // If index has not been passed, don't do anything.

			// Convert single index to array to perform loop.
			// This if statement, should never been run, because index should be always an array.
			if ( ! is_array( $input_index ) ) {
				$run_index[] = $input_index;
				Log::debug( esc_html__( '$input_index was not array in manipulate_external_node()', 'no-unsafe-inline' ) );
			} else {
				$run_index = $input_index;
			}
			foreach ( $run_index as $index ) {
				if ( false !== $index && ! is_null( $this->external_rows ) ) { // The node is whitelisted.
					if ( ! $node->hasAttribute( 'integrity' ) ) { // We don't modify integrity attrs set by others plugins.
						$row    = $this->external_rows[ $index ];
						$hashes = array();
						foreach ( array(
							'sha256' => $use256,
							'sha384' => $use384,
							'sha512' => $use512,
						) as $algo => $in_use ) {
							if ( $in_use && ! empty( $row->$algo ) ) {
								$hashes[] = $algo . '-' . Utils::safe_strval( $row->$algo );
							}
						}
						// In some cases external API cannot support integrity in a consistent way.
						// i.e. the CSS returned by the googlefonts API is different for different browsers.
						// In this cases we don't add integrity to the resources.
						$node_name = strtolower( $node->nodeName );
						$sourcestr = strval( $node->getAttribute( 'script' === $node_name ? 'src' : 'href' ) );
						if ( ! empty( $hashes )
							&& ( ( 'script' === $node_name && 1 === $options['sri_script'] ) || ( 'link' === $node_name && 1 === $options['sri_link'] ) )
							&& '' !== $sourcestr && true === $this->api_support_integrity( $sourcestr )
						) {
							$node->setAttribute( 'integrity', implode( ' ', $hashes ) );
							if ( ! $node->hasAttribute( 'crossorigin' ) ) {
								$node->setAttribute( 'crossorigin', 'anonymous' );
							}
							// A hash allows an external script only with the integrity attribute.
							if ( $add_hashes ) {
								foreach ( $hashes as $hash_with_options ) {
									$local_wl = array(
										'directive' => $directive,
										'source'    => $hash_with_options,
									);
									if ( ! in_array( $local_wl, $this->csp_local_whitelist, true ) ) {
										$this->csp_local_whitelist[] = $local_wl;
									}
								}
							}
						}
					} elseif ( $add_hashes ) { // The node has got integrity by other way: the attribute is left as it is.
						foreach ( $this->stored_integrity_values( $node, $this->external_rows[ $index ] ) as $hash_with_options ) {
							$local_wl = array(
								'directive' => $directive,
								'source'    => $hash_with_options,
							);
							if ( ! in_array( $local_wl, $this->csp_local_whitelist, true ) ) {
								$this->csp_local_whitelist[] = $local_wl;
							}
						}
					}
					if ( $add_nonce ) {
						// Adding nonce to CSP.
						$local_wl = array(
							'directive' => $directive,
							'source'    => 'nonce-' . $this->page_nonce,
						);
						if ( ! in_array( $local_wl, $this->csp_local_whitelist, true ) ) {
							$this->csp_local_whitelist[] = $local_wl;
						}
						// Adding nonce to node.
						$node->setAttribute( 'nonce', $this->page_nonce );
					}
				}
				// A node that is not whitelisted is left unchanged: integrity is added only to whitelisted resources.
			}
		}
	}

	/**
	 * The values of the integrity attribute of a node that are hashes stored for its row
	 *
	 * In CSP3 a hash in script-src allows any external script whose integrity attribute
	 * has that hash, from any host: the values of the attribute go in the policy only if
	 * they are the hashes stored in the database for the whitelisted resource. Otherwise an
	 * injected <script src="whitelisted URL" integrity="sha256-X"> would allow another
	 * injected <script src="https://elsewhere/" integrity="sha256-X">.
	 *
	 * @since 1.4.0
	 * @access private
	 * @param \DOMElement|\Dom\Element $node The node with the integrity attribute.
	 * @param \stdClass                $row  The row of the whitelisted resource in external_rows.
	 * @return array<string> The values to put in the policy (algorithm-base64, without options).
	 */
	private function stored_integrity_values( $node, $row ) {
		$values    = array();
		$attribute = preg_split( '/\s+/', trim( strval( $node->getAttribute( 'integrity' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( is_array( $attribute ) ? $attribute : array() as $value ) {
			$parts = explode( '-', $value, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$algo   = strtolower( $parts[0] );
			$digest = explode( '?', $parts[1], 2 )[0];
			if ( in_array( $algo, array( 'sha256', 'sha384', 'sha512' ), true ) && isset( $row->$algo ) && is_string( $row->$algo ) && '' !== $row->$algo && $digest === $row->$algo ) {
				$values[] = $algo . '-' . $digest;
			} else {
				Log::debug(
					sprintf(
						// translators: %1$s is a value of an integrity attribute, %2$s is the URL of a resource.
						esc_html__( 'The integrity value %1$s of %2$s is not a hash stored for the resource: not added to the policy.', 'no-unsafe-inline' ),
						esc_html( $value ),
						esc_html( Utils::safe_strval( $row->src_attrib ?? '' ) )
					)
				);
			}
		}
		return $values;
	}

	/**
	 * Check if a src origin can support integrity
	 *
	 * Since 1.4.0 the entries of the list are compared with the host of the URL (see
	 * Nunil_Lib_Utils::is_not_sri_source()), not searched in the whole URL.
	 *
	 * @since 1.1.0
	 * @param string $sourcestr The url of the external resource.
	 * @return bool TRUE if detected api supports integrity
	 */
	private function api_support_integrity( $sourcestr ) {
		if ( '' === $sourcestr ) {
			return false;
		}
		$not_sri_sources = array(
			'fonts.googleapis', // https://github.com/google/fonts/issues/473 .
			'consent.cookiebot.com', // https://support.cookiebot.com/hc/en-us/community/posts/360029353353-Subresource-Integrity-SRI-and-Cookiebot .
			'cookie-cdn.cookiepro.com', // https://wordpress.org/support/topic/cookie-pro-script-gets-blocked-from-time-to-time/ .
			// Since 1.4.0: content that changes at the same address, often without CORS (then any integrity blocks the file).
			'www.googletagmanager.com', // gtag.js and gtm.js (Google Analytics 4, Tag Manager).
			'www.google-analytics.com', // analytics.js, ga.js.
			'www.google.com/recaptcha/', // reCAPTCHA api.js (only this path of www.google.com).
			'www.recaptcha.net/recaptcha/', // reCAPTCHA api.js, alternative host.
			'maps.googleapis.com', // Maps JavaScript API: https://developers.google.com/maps/documentation/javascript/content-security-policy .
			'js.stripe.com', // Stripe.js: no published hashes, updated at the same address.
			'www.paypal.com/sdk/js', // PayPal JavaScript SDK: https://developer.paypal.com/sdk/js/csp/ .
			'kit.fontawesome.com', // Font Awesome Kits: https://fontawesome.com/docs/web/troubleshoot .
			'use.typekit.net', // Adobe Fonts: https://helpx.adobe.com/fonts/using/content-security-policy.html .
		);

		$not_sri_sources = (array) apply_filters( 'no_unsafe_inline_not_sri_sources', $not_sri_sources );

		return ! Utils::is_not_sri_source( $sourcestr, $not_sri_sources );
	}

	/**
	 * Check if a inline script or style is directly whitelisted
	 *
	 * @since 1.0.0
	 * @access private
	 * @param array<string> $hashes The sha hashes array.
	 * @param string        $tagname The tagname: script or style.
	 * @param string        $event The event_handler (used when checkin an hash).
	 * @return mixed The Index of array if whitelisted, else false
	 */
	private function check_single_whitelist( $hashes, $tagname, $event = null ) {
		$in_use = $hashes['in_use'];
		$fhash  = $hashes[ $in_use ];

		if ( ! is_null( $event ) ) {
			$list_name = 'events_rows';
			$list      = $this->events_rows;
		} else {
			$list_name = 'inline_rows';
			$list      = $this->inline_rows;
		}
		if ( ! is_null( $list ) ) {
			if ( ! isset( $this->hash_index[ $list_name ][ $in_use ] ) ) {
				$this->hash_index[ $list_name ][ $in_use ] = array();
				foreach ( $list as $index => $obj ) {
					if ( isset( $obj->$in_use ) && is_string( $obj->$in_use ) ) {
						$this->hash_index[ $list_name ][ $in_use ][ $obj->$in_use ][] = $index;
					}
				}
			}
			$candidates = isset( $this->hash_index[ $list_name ][ $in_use ][ $fhash ] ) ? $this->hash_index[ $list_name ][ $in_use ][ $fhash ] : array();
			foreach ( $candidates as $index ) {
				$obj = $list[ $index ];
				if ( $fhash === $obj->$in_use && ( 'v-capt' === $obj->tagname || $tagname === $obj->tagname ) && ( null === $event || $event === $obj->event_attribute ) ) {
					if ( '1' === $obj->whitelist ) {
						return $index;
					} else {
						return false;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Check if the normalized hash of a content is whitelisted
	 *
	 * The variants of a whitelisted content that differ only in the value of some tokens
	 * (nonces of WordPress, times: see Nunil_Lib_Utils::normalize_tokens()) are allowed
	 * without clustering, even after a single capture: the normalized hash of the new
	 * variant is the one of the whitelisted row. Same tag and event attribute as the check
	 * of the hash. Only with the option normalize_tokens and the DB version 1.2.
	 *
	 * @since 1.4.0
	 * @access private
	 * @param string      $content The content.
	 * @param bool        $utf8    Convert the content to UTF-8, as for its hashes.
	 * @param string      $tagname The tag name.
	 * @param string|null $event   The event attribute, null if the content is not an event handler.
	 * @return bool
	 */
	private function check_normalized_whitelist( $content, $utf8, $tagname, $event = null ) {
		if ( ! $this->normalizes_tokens() ) {
			return false;
		}
		$list_name = is_null( $event ) ? 'inline_rows' : 'events_rows';
		$list      = $this->$list_name;
		if ( ! is_array( $list ) ) {
			return false;
		}
		$normalized_hash = Nunil_Lib_Db::normalized_hash( $content, $utf8 );
		if ( null === $normalized_hash ) {
			return false;
		}
		if ( ! isset( $this->normalized_index[ $list_name ] ) ) {
			$this->normalized_index[ $list_name ] = array();
			foreach ( $list as $index => $obj ) {
				if ( isset( $obj->normalized_sha256 ) && is_string( $obj->normalized_sha256 ) && '1' === $obj->whitelist ) {
					$this->normalized_index[ $list_name ][ $obj->normalized_sha256 ][] = $index;
				}
			}
		}
		$candidates = isset( $this->normalized_index[ $list_name ][ $normalized_hash ] ) ? $this->normalized_index[ $list_name ][ $normalized_hash ] : array();
		foreach ( $candidates as $index ) {
			$obj = $list[ $index ];
			if ( ( 'v-capt' === $obj->tagname || $tagname === $obj->tagname ) && ( null === $event || $event === $obj->event_attribute ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the variants of the whitelisted contents are recognized by their normalized hash
	 *
	 * Option normalize_tokens (enabled when missing, as its default) and DB version 1.2.
	 *
	 * @since 1.4.0
	 * @access private
	 * @return bool
	 */
	private function normalizes_tokens() {
		if ( null === $this->normalize_tokens ) {
			$options                = (array) get_option( 'no-unsafe-inline' );
			$this->normalize_tokens = ( ! isset( $options['normalize_tokens'] ) || 1 === $options['normalize_tokens'] ) && Nunil_Lib_Db::norm_ready();
		}
		return $this->normalize_tokens;
	}

	/**
	 * Maximum distance of a content from the samples of a cluster
	 *
	 * It is the radius used by DBSCAN to build the clusters (global settings).
	 *
	 * @since 1.3.1
	 * @access private
	 * @param string $type 'inline' for scripts and styles, 'event' for event handlers.
	 * @return float
	 */
	private function get_cluster_max_distance( $type ) {
		if ( ! isset( $this->cluster_max_distance[ $type ] ) ) {
			$gls                                 = new Nunil_Global_Settings();
			$this->cluster_max_distance[ $type ] = floatval( 'event' === $type ? $gls->dbscan_epsilon_evh : $gls->dbscan_epsilon_inl );
		}
		return $this->cluster_max_distance[ $type ];
	}

	/**
	 * Check if a inline script or style is classified in a whitelist cluster
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $lsh_hex_digest Nilsimsa digest.
	 * @param string $tagname The tagname.
	 * @param string $event Event handlers html attribute.
	 * @throws \NUNIL\Nunil_Exception Estimator could not be trained.
	 * @return string|false The clustername if whitelisted, else false
	 */
	private function check_cluster_whitelist( $lsh_hex_digest, $tagname, $event = null ) {
		try {
			try {
				// Only the samples within the radius vote (since 1.4.0), see Nunil_Knn_Predictor.
				$max_distance = $this->get_cluster_max_distance( null === $event ? 'inline' : 'event' );
				if ( is_null( $event ) && 'script' === $tagname && isset( $this->inline_scripts_classifier ) ) {
					$predicted_label = Nunil_Knn_Predictor::predict_label( $this->inline_scripts_classifier, $lsh_hex_digest, $max_distance );
					$list_name       = 'inline_rows';
				} elseif ( is_null( $event ) && 'script' !== $tagname && isset( $this->internal_css_classifier ) ) {
					$predicted_label = Nunil_Knn_Predictor::predict_label( $this->internal_css_classifier, $lsh_hex_digest, $max_distance );
					$list_name       = 'inline_rows';
				} elseif ( null !== $event && isset( $this->event_handlers_classifier ) ) {
					$combined_predicted_label = Nunil_Knn_Predictor::predict_label( $this->event_handlers_classifier, $lsh_hex_digest, $max_distance );
					$label_parts              = explode( '#', $combined_predicted_label, 2 );
					if ( 2 !== count( $label_parts ) ) {
						return false;
					}
					$my_evh          = $label_parts[0];
					$predicted_label = $label_parts[1];
					$list_name       = 'events_rows';
				} else {
					return false;
				}
			} catch ( \Rubix\ML\Exceptions\RuntimeException $e ) {
				throw new Nunil_Exception( esc_html__( 'estimator could not be trained: ', 'no-unsafe-inline' ) . esc_html( $e->getMessage() ), 3030, 3 );
			}
		} catch ( Nunil_Exception $e ) {
			$e->logexception();
			return false;
		}

		$list = $this->$list_name;
		if ( ! is_array( $list ) || '' === $predicted_label || 'Unclustered' === $predicted_label ) {
			return false;
		}
		if ( ! isset( $this->cluster_index[ $list_name ] ) ) {
			$this->cluster_index[ $list_name ] = array();
			foreach ( $list as $index => $obj ) {
				if ( is_string( $obj->clustername ) ) {
					$this->cluster_index[ $list_name ][ $obj->clustername ][] = $index;
				}
			}
		}

		/*
		 * The label is accepted only if the content is within the radius used by DBSCAN to build
		 * the clusters (dbscan_epsilon_*) from at least one sample of the predicted cluster:
		 * contents unrelated to every cluster are not whitelisted. Only the samples within the
		 * radius vote, so the check fails only when the fast prediction can not be used
		 * (predict() of Rubix on the whole model).
		 */
		$distance     = new Nunil_Hamming_Distance();
		$whitelisted  = false;
		$near         = false;
		$near_db      = false;
		$min_distance = INF;
		$candidates   = isset( $this->cluster_index[ $list_name ][ $predicted_label ] ) ? $this->cluster_index[ $list_name ][ $predicted_label ] : array();
		foreach ( $candidates as $index ) {
			$obj = $list[ $index ];
			if ( $predicted_label !== $obj->clustername ) {
				continue;
			}
			if ( null !== $event && $my_evh !== $obj->event_attribute ) {
				continue;
			}
			if ( ! $whitelisted && '1' === $obj->whitelist && ( 'v-capt' === $obj->tagname || $tagname === $obj->tagname ) ) {
				$whitelisted = true;
			}
			if ( ! $near_db && is_string( $obj->nilsimsa ) && '' !== $obj->nilsimsa ) {
				$sample_distance = $distance->compute( array( $lsh_hex_digest ), array( $obj->nilsimsa ) );
				$min_distance    = min( $min_distance, $sample_distance );
				if ( $sample_distance <= $max_distance ) {
					$near    = true;
					$near_db = empty( $obj->learned_in_page );
				}
			}
			if ( $whitelisted && $near_db ) {
				$this->cluster_by_database = true;
				return $predicted_label;
			}
		}
		if ( $whitelisted && $near ) {
			// Within the radius only of samples learned in this page: whitelisted, not learned.
			$this->cluster_by_database = false;
			return $predicted_label;
		}
		if ( $whitelisted ) {
			Log::debug(
				sprintf(
					// translators: %1$s is the name of a cluster, %2$s is a distance, %3$s is the maximum distance.
					esc_html__( 'Content not whitelisted: classified in cluster %1$s, but its nearest sample is at distance %2$s (maximum %3$s).', 'no-unsafe-inline' ),
					esc_html( $predicted_label ),
					esc_html( is_finite( $min_distance ) ? strval( $min_distance ) : '-' ),
					esc_html( strval( $max_distance ) )
				)
			);
		}
		return false;
	}

	/**
	 * Insert a new inline script or style in database
	 *
	 * If a new inline_script is allowed, because it has been classified in a cluster, we can insert this one in the database.
	 * This should help in further classifications, because we cannot know clusters' shape.
	 * This behaviour can be enabled by option page.
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string        $tagname It is script, style or the tag of the element of a style attribute.
	 * @param string        $content The script content inserted in DB.
	 * @param array<string> $hashes The sha hashes array.
	 * @param string        $nilsimsa Nilsimsa hexDigest.
	 * @param string        $predicted_label The current clustername.
	 * @return void
	 */
	private function insert_new_inline_in_db( $tagname, $content, $hashes, $nilsimsa, $predicted_label ): void {
		$cache_key   = 'inline_rows';
		$cache_group = 'no-unsafe-inline';
		wp_cache_delete( $cache_key, $cache_group );

		$in_use = $hashes['in_use'];

		Log::info(
			sprintf(
				// translators: %1$s is a tag name, %2$s is a hash, %3$s is the name of a cluster.
				esc_html__( 'Inline %1$s %2$s whitelisted by classification in cluster %3$s and added to the database.', 'no-unsafe-inline' ),
				esc_html( $tagname ),
				esc_html( $in_use . '-' . $hashes[ $in_use ] ),
				esc_html( $predicted_label )
			)
		);

		$pageurl = Nunil_Lib_Utils::get_page_url();
		/* Before inserting, check if the script is in db. */
		$script_id = DB::get_inl_id( $tagname, $hashes[ $in_use ] );
		if ( ! is_null( $script_id ) ) {
			// Cluster and whitelist if in DB.
			DB::upd_inl_cl_wl( $script_id, $predicted_label );

			$occ_id = DB::get_occ_id( $script_id, 'inline_scripts', $pageurl );

			if ( ! is_null( $occ_id ) ) {
				DB::update_lastseen( $occ_id );
			} else {
				DB::insert_occ_in_db( $script_id, 'inline_scripts', $pageurl );
			}
		} else {
			if ( 'script' === $tagname || 'style' === $tagname ) {
				$utf8 = true;
			} else {
				$utf8 = false;
			}
			// Style attributes have the tag name of their element and go in style-src, as in the capture.
			$directive = 'script' === $tagname ? 'script-src' : 'style-src';
			$script_id = DB::insert_inl_in_db( $directive, $tagname, $content, false, $utf8, $nilsimsa );
			if ( 0 >= $script_id ) {
				// Not inserted (logged by insert_inl_in_db()).
				return;
			}
			DB::upd_inl_cl_wl( $script_id, $predicted_label );

			DB::insert_occ_in_db( $script_id, 'inline_scripts' );
		}
		Utils::set_last_modified( 'inline_scripts' );
	}

	/**
	 * Insert a new script triggered by an event handler in db
	 *
	 * If a new event script is allowed, because it has been classified in a cluster, we can insert this one in the database.
	 * This should help in further classifications, because we cannot know clusters' shape.
	 * This behaviour can be enabled by option page.
	 *
	 * @since 1.2.0
	 * @access private
	 * @param array{"tagname": string, "tagid": string, "event_attribute": string, "script": string} $row Array of event handlers attributes.
	 * @param array<string>                                                                          $hashes The sha hashes array.
	 * @param string                                                                                 $nilsimsa Nilsimsa hexDigest.
	 * @param string                                                                                 $predicted_label The current clustername.
	 * @return void
	 */
	private function insert_new_event_in_db( $row, $hashes, $nilsimsa, $predicted_label ) {
		$cache_key   = 'events_rows';
		$cache_group = 'no-unsafe-inline';
		wp_cache_delete( $cache_key, $cache_group );

		$in_use = $hashes['in_use'];

		Log::info(
			sprintf(
				// translators: %1$s is an event attribute, %2$s is a tag name, %3$s is a hash, %4$s is the name of a cluster.
				esc_html__( 'Event handler %1$s of %2$s %3$s whitelisted by classification in cluster %4$s and added to the database.', 'no-unsafe-inline' ),
				esc_html( Utils::safe_strval( $row['event_attribute'] ) ),
				esc_html( Utils::safe_strval( $row['tagname'] ) ),
				esc_html( $in_use . '-' . $hashes[ $in_use ] ),
				esc_html( $predicted_label )
			)
		);

		$pageurl = Nunil_Lib_Utils::get_page_url();
		/* Before inserting, check if the script is in db. */
		$event_id = DB::get_evh_id( $row['tagname'], $row['tagid'], $row['event_attribute'], $hashes[ $in_use ] );
		if ( ! is_null( $event_id ) ) {
			// Cluster and whitelist if in DB.
			DB::upd_evh_cl_wl( $event_id, $predicted_label );

			$occ_id = DB::get_occ_id( $event_id, 'event_handlers', $pageurl );

			if ( ! is_null( $occ_id ) ) {
				DB::update_lastseen( $occ_id );
			} else {
				DB::insert_occ_in_db( $event_id, 'event_handlers', $pageurl );
			}
		} else {
			$row['nilsimsa'] = $nilsimsa;

			$event_id = DB::insert_evh_in_db( $row );
			if ( 0 >= $event_id ) {
				// Not inserted (logged by insert_evh_in_db()).
				return;
			}
			DB::upd_evh_cl_wl( $event_id, $predicted_label );

			DB::insert_occ_in_db( $event_id, 'event_handlers' );
		}
		Utils::set_last_modified( 'event_handlers' );
	}

	/**
	 * Allows the empty <style>
	 *
	 * The hash of the empty string goes in style-src:
	 * - with the inline styles by hash and fix_setattribute_style: a <style> added by a script
	 *   cannot receive the nonce, so no-unsafe-inline-fix-style.js inserts it empty and adds its
	 *   rules through CSSOM, which the policy does not govern; the empty element keeps its own
	 *   sheet, in its place in the cascade;
	 * - since 1.4.0, also whenever the plugin puts a nonce or a hash in style-src: an empty
	 *   <style> applies nothing, and the empty <style> elements of the pages (the one of the
	 *   Customizer, those that scripts insert empty and fill later) are no longer reported.
	 *   Not without them: a hash or a nonce makes the browsers ignore 'unsafe-inline', which a
	 *   site that does not manage the styles with the plugin may keep in style-src.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	private function allow_empty_style(): void {
		$plugin_options = \NUNIL\includes\No_Unsafe_Inline::request_options();
		if ( ! isset( $plugin_options['style-src_enabled'] ) || 1 !== $plugin_options['style-src_enabled'] ) {
			return;
		}
		$hash_mode = in_array( $this->inline_scripts_mode, array( 'sha256', 'sha384', 'sha512' ), true );
		$needed    = $hash_mode && isset( $plugin_options['fix_setattribute_style'] ) && 1 === $plugin_options['fix_setattribute_style'];
		foreach ( $this->csp_local_whitelist as $local ) {
			if ( 'style-src' === $local['directive'] && 1 === preg_match( '/^(?:nonce|sha256|sha384|sha512)-/', $local['source'] ) ) {
				$needed = true;
				break;
			}
		}
		if ( ! $needed ) {
			return;
		}
		$algorithm = $hash_mode ? $this->inline_scripts_mode : 'sha256';
		$empty     = array(
			'directive' => 'style-src',
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A hash source.
			'source'    => $algorithm . '-' . base64_encode( hash( $algorithm, '', true ) ),
		);
		if ( ! in_array( $empty, $this->csp_local_whitelist, true ) ) {
			$this->csp_local_whitelist[] = $empty;
		}
	}

	/**
	 * Insert into csp_local_whitelist sources for a whitelisted script/style
	 *
	 * @since 1.0.0
	 * @access private
	 * @param \DOMElement|\Dom\Element $node The DOMElement passed by reference.
	 * @param array<string>            $hashes Array of sha hashes.
	 * @param string                   $directive The csp -src directive.
	 * @return void
	 */
	private function allow_whitelisted( &$node, $hashes, $directive ): void {
		if ( 'nonce' === $this->inline_scripts_mode ) {
			/* Adding nonce to script in DOM */
			$node->setAttribute( 'nonce', $this->page_nonce );
			return;
		}
		$in_use = $hashes['in_use'];
		if ( in_array( $in_use, array( 'sha256', 'sha384', 'sha512' ), true ) ) {
			$this->csp_local_whitelist[] = array(
				'directive' => $directive,
				'source'    => $in_use . '-' . $hashes[ $in_use ],
			);
		}
	}

	/**
	 * Removes event handlers
	 *
	 * Removes event handlers attribute from html tags and
	 * prepares code to be output in a injected inline script
	 *
	 * @since 1.0.0
	 * @access private
	 * @return void
	 */
	private function script_clean_unsafe_hashes(): void {
		$nodelist = $this->get_nodes_w_events();
		if ( $nodelist ) {
			foreach ( $nodelist as $node ) {
				if ( $node instanceof \DOMElement || $node instanceof \Dom\Element ) {
					$rows = $this->get_event_handlers_in_node( $node );
					foreach ( $rows as $row ) {
						$decision = $this->decide( $row['script'], $row['tagname'], $row['event_attribute'], true );
						if ( ! $decision['allowed'] ) {
							continue;
						}
						$this->evh_allow_wl_hash( $node, $row['event_attribute'] );
						$this->queue_event_insert( $row, $decision );
					}
				}
			}
		}
	}

	/**
	 * Removes inline styles
	 *
	 * Removes style attribute from html tags and
	 * prepares code to be output in a injected inline <style>
	 *
	 * @since 1.0.0
	 * @access private
	 * @return void
	 */
	private function style_clean_unsafe_hashes(): void {
		$nodelist = $this->get_nodes_w_inline_style();
		if ( $nodelist ) {
			foreach ( $nodelist as $node ) {
				if ( $node instanceof \DOMElement || $node instanceof \Dom\Element ) {
					$row = $this->get_inline_style_in_node( $node );

					if ( false !== $row ) {
						$decision = $this->decide( $row['script'], $row['tagname'], null, false );
						if ( ! $decision['allowed'] ) {
							continue;
						}
						$this->ils_allow_wl_hash( $node );
						$this->queue_style_attribute_insert( $row, $decision );
					}
				}
			}
		}
	}

	/**
	 * Queues the insertion of an event handler whitelisted by cluster
	 *
	 * @since 1.4.0
	 * @param array{tagname: string, tagid: string, event_attribute: string, script: string}                                                                  $row      The event handler.
	 * @param array{hashes: array{sha256: string, sha384: string, sha512: string, in_use: string}, allowed: bool, cluster: string|false, digest: string|null} $decision The decision.
	 * @return void
	 */
	private function queue_event_insert( $row, $decision ): void {
		if ( false === $decision['cluster'] || ! is_string( $decision['digest'] ) ) {
			return;
		}
		$hashes         = $decision['hashes'];
		$lsh_hex_digest = $decision['digest'];
		$wl_cluster     = $decision['cluster'];
		$this->queue_cluster_insert(
			'event' . "\0" . $row['tagname'] . "\0" . $row['tagid'] . "\0" . $row['event_attribute'] . "\0" . $row['script'],
			function () use ( $row, $hashes, $lsh_hex_digest, $wl_cluster ) {
				$this->insert_new_event_in_db( $row, $hashes, $lsh_hex_digest, $wl_cluster );
			},
			$this->nunil_trainer_event,
			$lsh_hex_digest,
			$wl_cluster
		);
	}

	/**
	 * Queues the insertion of a style attribute whitelisted by cluster
	 *
	 * Added to the database like inline scripts and styles (until 1.3.x only learned in the page).
	 *
	 * @since 1.4.0
	 * @param array{tagname: string, script: string}                                                                                                          $row      The style attribute.
	 * @param array{hashes: array{sha256: string, sha384: string, sha512: string, in_use: string}, allowed: bool, cluster: string|false, digest: string|null} $decision The decision.
	 * @return void
	 */
	private function queue_style_attribute_insert( $row, $decision ): void {
		if ( false === $decision['cluster'] || ! is_string( $decision['digest'] ) ) {
			return;
		}
		$tagname        = $row['tagname'];
		$content        = $row['script'];
		$hashes         = $decision['hashes'];
		$lsh_hex_digest = $decision['digest'];
		$wl_cluster     = $decision['cluster'];
		$this->queue_cluster_insert(
			'inline' . "\0" . $tagname . "\0" . $content,
			function () use ( $tagname, $content, $hashes, $lsh_hex_digest, $wl_cluster ) {
				$this->insert_new_inline_in_db( $tagname, $content, $hashes, $lsh_hex_digest, $wl_cluster );
			},
			$this->nunil_trainer_style,
			$lsh_hex_digest,
			$wl_cluster
		);
	}

	/**
	 * Processes the documents of the srcdoc attributes of the iframes
	 *
	 * A srcdoc document has the policy of the page, but the script and the stylesheet that
	 * the plugin injects in the page do not reach it (and with the sandbox attribute the
	 * scripts of the page cannot reach it). Its whitelisted <script> and <style> elements get
	 * the nonce or their hash, its external resources are processed as those of the page,
	 * and its whitelisted event handlers and style attributes are left in place and allowed by
	 * their hashes, with 'unsafe-hashes' in script-src and style-src. The srcdoc attribute is
	 * written again only if its document changed (nonces, integrity attributes).
	 *
	 * The hashes allow also the same attributes in the page: only whitelisted contents.
	 *
	 * @since 1.4.0
	 * @param int $depth The level of the srcdoc documents (0 for those of the page).
	 * @return void
	 */
	private function manipulate_srcdoc_frames( $depth = 0 ): void {
		if ( $depth >= self::SRCDOC_MAX_DEPTH ) {
			return;
		}
		$options = \NUNIL\includes\No_Unsafe_Inline::request_options();
		$scripts = 1 === $options['script-src_enabled'];
		$styles  = 1 === $options['style-src_enabled'];
		foreach ( $this->get_srcdoc_frames() as $iframe ) {
			$source = self::attribute_value( $iframe, 'srcdoc' );
			$state  = $this->swap_document( $source );
			try {
				$before = $this->srcdoc_signature();
				// Mutation XSS as in checked_output(): the srcdoc documents are not in the page.
				$input = $this->needs_output_check( $source ) ? $this->active_signature( $this->domdocument ) : null;
				if ( $scripts ) {
					$list = $this->get_inline_scripts();
					if ( $list && 0 < $list->length ) {
						$this->allow_inline( $list, 'script' );
					}
					$this->allow_attributes_by_hash( 'script-src', self::NODES_ALL );
				}
				if ( $styles ) {
					$list = $this->get_internal_css();
					if ( $list && 0 < $list->length ) {
						$this->allow_inline( $list, 'style' );
					}
					$this->allow_attributes_by_hash( 'style-src', self::NODES_ALL );
				}
				$this->manipulate_external_scripts();
				$this->manipulate_srcdoc_frames( $depth + 1 );
				$html = $this->srcdoc_signature() !== $before ? $this->srcdoc_html() : null;
				if ( null !== $html && null !== $input ) {
					$divergent = $this->divergent_content( $html, $input );
					$repaired  = empty( $divergent ) ? null : $this->repaired_output( $html, $input, $divergent );
					if ( null !== $repaired ) {
						Log::error(
							sprintf(
								// translators: %1$s is the name of the HTML parser, %2$s a list of HTML elements and attributes.
								esc_html__( 'The srcdoc of an iframe written by the plugin (%1$s) would contain active content that the browsers do not see in the srcdoc generated by WordPress (mutation XSS): that content has been removed from the srcdoc. Content: %2$s', 'no-unsafe-inline' ),
								esc_html( $this->dommethod ),
								esc_html( self::divergence_list( $divergent ) )
							)
						);
						$html = $repaired;
					} elseif ( ! empty( $divergent ) ) {
						Log::error(
							sprintf(
								// translators: %1$s is the name of the HTML parser, %2$s a list of HTML elements and attributes.
								esc_html__( 'The srcdoc of an iframe written by the plugin (%1$s) would contain active content that the browsers do not see in the srcdoc generated by WordPress (mutation XSS): the srcdoc has been left as it was. Content: %2$s', 'no-unsafe-inline' ),
								esc_html( $this->dommethod ),
								esc_html( self::divergence_list( $divergent ) )
							)
						);
						$html = null;
					}
				}
			} finally {
				$this->restore_document( $state );
			}
			if ( null !== $html ) {
				$iframe->setAttribute( 'srcdoc', trim( $html ) );
			}
		}
	}

	/**
	 * The elements and attributes of the current srcdoc document
	 *
	 * The manipulation changes only attributes: the document is written again only if they
	 * changed.
	 *
	 * @since 1.4.0
	 * @return string
	 */
	private function srcdoc_signature() {
		$signature = '';
		foreach ( $this->domdocument->getElementsByTagName( '*' ) as $element ) {
			$signature .= "\0<" . $element->nodeName;
			foreach ( $element->attributes as $attribute ) {
				$signature .= "\0" . $attribute->nodeName . '=' . $attribute->value;
			}
		}
		return $signature;
	}

	/**
	 * The HTML of the current srcdoc document
	 *
	 * @since 1.4.0
	 * @return string
	 */
	private function srcdoc_html() {
		$this->collapse_templates();
		$this->cdata_to_text( true );
		$html = $this->save_html();
		return is_string( $html ) ? $html : '';
	}

	/**
	 * Allows by hash the whitelisted event handlers or style attributes
	 *
	 * The attributes stay in place: the hash of each whitelisted one goes in the directive,
	 * with 'unsafe-hashes'. In nonce mode the hashes are SHA-256. Used where the injected
	 * script and stylesheet do not reach (content of the templates, srcdoc documents) and,
	 * for the whole page, with the option use_unsafe-hashes.
	 *
	 * @since 1.4.0
	 * @param string $directive script-src for the event handlers, style-src for the style attributes.
	 * @param string $templates NODES_IN_TEMPLATES or NODES_ALL.
	 * @return void
	 */
	private function allow_attributes_by_hash( $directive, $templates ): void {
		$nodelist = 'script-src' === $directive ? $this->get_nodes_w_events( $templates ) : $this->get_nodes_w_inline_style( $templates );
		if ( ! $nodelist ) {
			return;
		}
		foreach ( $nodelist as $node ) {
			if ( ! $node instanceof \DOMElement && ! $node instanceof \Dom\Element ) {
				continue;
			}
			if ( 'script-src' === $directive ) {
				foreach ( $this->get_event_handlers_in_node( $node ) as $row ) {
					$decision = $this->decide( $row['script'], $row['tagname'], $row['event_attribute'], true );
					if ( $decision['allowed'] ) {
						$this->allow_attribute_hash( $directive, $row['script'] );
						$this->queue_event_insert( $row, $decision );
					}
				}
			} else {
				$row = $this->get_inline_style_in_node( $node );
				if ( false === $row ) {
					continue;
				}
				$decision = $this->decide( $row['script'], $row['tagname'], null, false );
				if ( $decision['allowed'] ) {
					$this->allow_attribute_hash( $directive, $row['script'] );
					$this->queue_style_attribute_insert( $row, $decision );
				}
			}
		}
	}

	/**
	 * Adds to a directive the hash of an attribute and 'unsafe-hashes'
	 *
	 * @since 1.4.0
	 * @param string $directive The directive.
	 * @param string $value     The value of the attribute.
	 * @return void
	 */
	private function allow_attribute_hash( $directive, $value ): void {
		$algo = in_array( $this->inline_scripts_mode, array( 'sha256', 'sha384', 'sha512' ), true ) ? $this->inline_scripts_mode : 'sha256';
		$hash = self::calculate_hash( $algo, $value, true );
		if ( false === $hash ) {
			return;
		}
		foreach ( array( 'unsafe-hashes', $algo . '-' . $hash ) as $source ) {
			$local = array(
				'directive' => $directive,
				'source'    => $source,
			);
			if ( ! in_array( $local, $this->csp_local_whitelist, true ) ) {
				$this->csp_local_whitelist[] = $local;
			}
		}
	}

	/**
	 * Moves an event handler from its attribute to the injected script
	 *
	 * The attribute is removed and the element gets, in data-nunil-evh, the token of the
	 * handler (one for each distinct event and code; tokens separated by spaces if the
	 * element has more handlers). The injected script (see evh_script()) attaches the
	 * handlers to the elements with those tokens. The id of the element is not used nor
	 * added: until 1.3.x getElementById() attached the handler to the first element with
	 * a duplicated id.
	 *
	 * @since 1.0.0
	 * @access private
	 * @param \DOMElement|\Dom\Element $node The current DOMNode.
	 * @param string                   $evh The event handler attribute name.
	 * @return void
	 */
	private function evh_allow_wl_hash( &$node, $evh ): void {
		$code = self::attribute_value( $node, $evh );
		$node->removeAttribute( $evh );
		$event = strtolower( substr( $evh, 2 ) );

		if ( '' === $this->evh_prefix ) {
			$prefix           = preg_replace( '/[^A-Za-z0-9]/', '', $this->generate_nonce() );
			$this->evh_prefix = substr( is_string( $prefix ) ? $prefix : '', 0, 16 );
		}
		if ( ( 'load' === $event || 'error' === $event ) && ! in_array( strtolower( $node->nodeName ), array( 'body', 'frameset' ), true ) ) {
			$this->evh_needs_recorder = true;
		}
		$key = $event . "\0" . $code;
		if ( ! isset( $this->evh_tokens[ $key ] ) ) {
			$token                        = $this->evh_prefix . '-' . count( $this->evh_tokens );
			$this->evh_tokens[ $key ]     = $token;
			$this->evh_handlers[ $token ] = array( $event, $code );
		}
		$token = $this->evh_tokens[ $key ];

		// Tokens already in the page (not of this page) are dropped.
		$tokens = array();
		if ( $node->hasAttribute( 'data-nunil-evh' ) ) {
			foreach ( explode( ' ', strval( $node->getAttribute( 'data-nunil-evh' ) ) ) as $old ) {
				if ( 0 === strpos( $old, $this->evh_prefix . '-' ) ) {
					$tokens[] = $old;
				}
			}
		}
		if ( ! in_array( $token, $tokens, true ) ) {
			$tokens[] = $token;
		}
		$node->setAttribute( 'data-nunil-evh', implode( ' ', $tokens ) );
	}

	/**
	 * Returns the script that attaches the event handlers moved from the attributes
	 *
	 * Each handler runs as an event handler attribute runs in the browsers:
	 * - its code is the body of function (event) { … } (for the error event of window:
	 *   function (event, source, lineno, colno, error));
	 * - the function is assigned to the event handler property of the element (el.onclick):
	 *   a function, not a string, so CSP allows it. As for the attribute, the browser calls it
	 *   with this = the element, cancels the event if it returns false (beforeunload: any
	 *   value; error of window: true), forwards to window the window events written on
	 *   <body> or <frameset> (onload, onresize, onbeforeunload, onhashchange, …) and lets the
	 *   page remove or replace it (this.onload = null). addEventListener() only for the
	 *   events without a property in that browser;
	 * - the names in the code are looked up on the element, then on its form (for the
	 *   form-associated elements), then on the document, then in the global scope (for the
	 *   window events of <body>: only the global scope). The browsers create the function in
	 *   these scopes; here the same chain is made with with statements (allowed: the script
	 *   is not in strict mode, and CSP does not block them), so that e.g. value means
	 *   this.value and open() means document.open();
	 * - load and error events of elements dispatched before the script runs (the script is
	 *   at the end of <body>: stylesheets and preloads, images, classic scripts) are
	 *   recorded by EVH_RECORDER at the start of <head>, and their handlers are run at once
	 *   with a synthetic event (target = the element). The state of the element (complete,
	 *   sheet) is not enough: it changes before the event is dispatched.
	 *
	 * @since 1.4.0
	 * @access private
	 * @return string Empty if there are no handlers.
	 */
	private function evh_script() {
		if ( array() === $this->evh_handlers ) {
			return '';
		}
		$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$entries    = array();
		foreach ( $this->evh_handlers as $token => $handler ) {
			list( $event, $code ) = $handler;
			$code                 = self::escape_script_content( $code );
			$function             = "function (event) {\n" . $code . "\n}";
			if ( 'error' === $event ) {
				$function = "__nunil_w ? function (event, source, lineno, colno, error) {\n" . $code . "\n} : " . $function;
			}
			$entries[] = Utils::safe_strval( wp_json_encode( $token, $json_flags ) ) . ': [' . Utils::safe_strval( wp_json_encode( $event, $json_flags ) ) . ', function (__nunil_d, __nunil_f, __nunil_e, __nunil_w) { with (__nunil_d) with (__nunil_f) with (__nunil_e) { return ' . $function . '; } }]';
		}

		/*
		 * The handlers are created in the argument of the function, that is in the global
		 * scope: the variables of the runtime are not visible to their code.
		 */
		return "(function (H) {\n" . self::EVH_RUNTIME . "})({\n" . implode( ",\n", $entries ) . "\n});\n";
	}

	/**
	 * Script at the start of <head> that records the load and error events of the elements
	 *
	 * The events do not bubble, but a capturing listener on the document receives them.
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const EVH_RECORDER = "(function () {\nvar s = { load: new WeakSet(), error: new WeakSet() };\nwindow.__nunil_evh_seen = s;\nfunction r(e) { if (e.target && 1 === e.target.nodeType) { s[e.type].add(e.target); } }\ndocument.addEventListener('load', r, true);\ndocument.addEventListener('error', r, true);\n})();\n";

	/**
	 * Code that attaches the handlers of evh_script() (argument H) to the elements
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const EVH_RUNTIME = <<<'JS'
var W = ' blur error focus load resize scroll afterprint beforeprint beforeunload hashchange languagechange message messageerror offline online pagehide pagereveal pageshow pageswap popstate rejectionhandled storage unhandledrejection unload ';
var F = /^(BUTTON|FIELDSET|INPUT|OBJECT|OUTPUT|SELECT|TEXTAREA)$/;
var S = window.__nunil_evh_seen;
function happened(el, type) {
	return !!(S && S[type] && S[type].has(el));
}
function bind(el, h) {
	var type = h[0],
		prop = 'on' + type,
		win = -1 !== W.indexOf(' ' + type + ' ') && ('BODY' === el.tagName || 'FRAMESET' === el.tagName),
		fn = win ? h[1]({}, {}, {}, true) : h[1](el.ownerDocument, (F.test(el.tagName) && el.form) || {}, el, false),
		ev;
	if (prop in el) {
		el[prop] = fn;
	} else {
		el.addEventListener(type, function (e) {
			if (false === fn.call(el, e)) { e.preventDefault(); }
		});
	}
	if (!win && happened(el, type)) {
		ev = new Event(type);
		try {
			Object.defineProperty(ev, 'target', { value: el });
			Object.defineProperty(ev, 'currentTarget', { value: el });
		} catch (x) {
			// The handler gets the event without target.
		}
		fn.call(el, ev);
	}
}
var nodes = document.querySelectorAll('[data-nunil-evh]'), i, j, el, t;
for (i = 0; i < nodes.length; i++) {
	el = nodes[i];
	t = el.getAttribute('data-nunil-evh').split(' ');
	el.removeAttribute('data-nunil-evh');
	for (j = 0; j < t.length; j++) {
		if (Object.prototype.hasOwnProperty.call(H, t[j])) {
			try {
				bind(el, H[t[j]]);
			} catch (x) {
				setTimeout(function () { throw x; });
			}
		}
	}
}

JS;

	/**
	 * Moves a style attribute to the injected stylesheet and script
	 *
	 * The attribute is removed. Each distinct style gets a token: the element gets the
	 * class nunil-fly-<token> and the attribute data-nunil-ils="<token>".
	 * - The injected stylesheet at the end of <head> has the rule
	 *   [data-nunil-ils="<token>"].nunil-fly-<token> { … }: it applies the style from the
	 *   first rendering, but as a rule of specificity (0,2,0), so selectors with an id and
	 *   !important rules of the theme win over it.
	 * - The injected script at the end of <body> (ils_script()) sets the declarations as
	 *   the inline style of the element through CSSOM (el.style.cssText, not blocked by CSP),
	 *   then removes the class and the attribute: from then on the element has a real inline
	 *   style, with its specificity and its !important, that the scripts of the page can
	 *   read and change (el.style.display = …).
	 * Until 1.3.x only the class rule existed (one class per element): it lost against
	 * id selectors and !important rules, and it kept winning against later changes of the
	 * inline style, which mutation-observer.js tried to follow.
	 *
	 * @since 1.0.0
	 * @since 1.4.0 Token per distinct style, data-nunil-ils, applied with CSSOM.
	 * @access private
	 * @param \DOMElement|\Dom\Element $node The current DOMNode.
	 * @return void
	 */
	private function ils_allow_wl_hash( &$node ): void {
		$style = trim( self::attribute_value( $node, 'style' ) );
		$node->removeAttribute( 'style' );
		if ( '' !== $style && ';' !== substr( $style, -1 ) ) {
			$style .= ';';
		}

		if ( '' === $this->ils_prefix ) {
			$prefix           = preg_replace( '/[^A-Za-z0-9]/', '', $this->generate_nonce() );
			$this->ils_prefix = substr( is_string( $prefix ) ? $prefix : '', 0, 16 );
		}
		if ( ! isset( $this->ils_tokens[ $style ] ) ) {
			$token                      = $this->ils_prefix . '-' . count( $this->ils_tokens );
			$this->ils_tokens[ $style ] = $token;
			$this->ils_styles[ $token ] = $style;

			// </ would close the <style> element: <\/ is the same in CSS.
			$this->injected_inline_style .= '[data-nunil-ils="' . $token . '"].nunil-fly-' . $token . '{' . str_replace( '</', '<\/', $style ) . ' }' . PHP_EOL;
		}
		$token = $this->ils_tokens[ $style ];

		$class = trim( strval( $node->getAttribute( 'class' ) ) );
		$node->setAttribute( 'class', ( '' === $class ? '' : $class . ' ' ) . 'nunil-fly-' . $token );
		$node->setAttribute( 'data-nunil-ils', $token );
	}

	/**
	 * Returns the script that applies the style attributes moved by ils_allow_wl_hash()
	 *
	 * For each element with data-nunil-ils, the declarations go before the inline style
	 * already set by scripts that ran before (which wins, as it would have won over the
	 * attribute); then the class nunil-fly-<token> and the attribute are removed.
	 *
	 * @since 1.4.0
	 * @access private
	 * @return string Empty if there are no style attributes.
	 */
	private function ils_script() {
		if ( array() === $this->ils_styles ) {
			return '';
		}
		$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
		$entries    = array();
		foreach ( $this->ils_styles as $token => $style ) {
			$entries[] = Utils::safe_strval( wp_json_encode( $token, $json_flags ) ) . ': ' . Utils::safe_strval( wp_json_encode( $style, $json_flags ) );
		}
		return "(function (S) {\n" . self::ILS_RUNTIME . "})({\n" . implode( ",\n", $entries ) . "\n});\n";
	}

	/**
	 * Code that applies the styles of ils_script() (argument S) to the elements
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const ILS_RUNTIME = <<<'JS'
var nodes = document.querySelectorAll('[data-nunil-ils]'), i, el, t;
for (i = 0; i < nodes.length; i++) {
	el = nodes[i];
	t = el.getAttribute('data-nunil-ils');
	if (Object.prototype.hasOwnProperty.call(S, t)) {
		el.style.cssText = S[t] + el.style.cssText;
		el.classList.remove('nunil-fly-' + t);
	}
	el.removeAttribute('data-nunil-ils');
}

JS;

	/**
	 * Makes code safe to be written inside a <script> element
	 *
	 * The content of a <script> ends at the first "</script" and "<!--" changes how the
	 * parser looks for the end: both are written with a backslash, which inside JavaScript
	 * strings, template literals and regular expressions does not change their value.
	 *
	 * @since 1.3.1
	 * @access private
	 * @param string $code JavaScript code.
	 * @return string
	 */
	private static function escape_script_content( $code ) {
		$escaped = preg_replace( array( '#</(script)#i', '#<!--#' ), array( '<\\/$1', '<\\!--' ), $code );
		return is_string( $escaped ) ? $escaped : $code;
	}

	/**
	 * Injects the created inline <script> and whitelists it
	 *
	 * @since 1.0.0
	 * @access private
	 * @return void
	 */
	private function inject_inline_script(): void {
		$content = $this->evh_script();
		if ( '' !== $content ) {
			$script_node = $this->domdocument->createElement( 'script' );
			$script_node->setAttribute( 'type', 'text/javascript' );
			$script_node->appendChild( $this->domdocument->createTextNode( $content ) );
			$this->allow_injected_script( $script_node, $content );

			$body_node = $this->domdocument->getElementsByTagName( 'body' );
			if ( 0 < $body_node->length ) {
				$body_node = $body_node->item( 0 );
			}
			if ( ! is_null( $body_node ) ) {
				if ( is_a( $body_node, '\DOMElement' ) || is_a( $body_node, '\Dom\Element' ) ) {
					$body_node->appendChild( $script_node );
				}
			}
		}

		if ( '' !== $content && $this->evh_needs_recorder ) {
			$recorder_node = $this->domdocument->createElement( 'script' );
			$recorder_node->setAttribute( 'type', 'text/javascript' );
			$recorder_node->appendChild( $this->domdocument->createTextNode( self::EVH_RECORDER ) );
			$this->allow_injected_script( $recorder_node, self::EVH_RECORDER );

			$head_node_list = $this->domdocument->getElementsByTagName( 'head' );
			if ( 0 < $head_node_list->length ) {
				$head_node = $head_node_list->item( 0 );
				if ( ! is_null( $head_node ) ) {
					// After <meta charset>, if it is the first element: it has to stay in the first 1024 bytes.
					// The first element is looked for among the child nodes: DOMElement::$firstElementChild
					// exists only since PHP 8.0.
					// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
					$before = $head_node->firstChild;
					$first  = $head_node->firstChild;
					while ( null !== $first && XML_ELEMENT_NODE !== $first->nodeType ) {
						$first = $first->nextSibling;
					}
					if ( ( $first instanceof \DOMElement || $first instanceof \Dom\Element ) && 'meta' === strtolower( $first->nodeName ) && $first->hasAttribute( 'charset' ) ) {
						$before = $first->nextSibling;
					}
					// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					if ( null === $before ) {
						$head_node->appendChild( $recorder_node );
					} else {
						$head_node->insertBefore( $recorder_node, $before );
					}
				}
			}
		}
	}

	/**
	 * Allows an injected inline <script> (nonce or hash in the policy)
	 *
	 * @since 1.4.0
	 * @access private
	 * @param \DOMElement|\Dom\Element $script_node The <script> element.
	 * @param string                   $content     Its code.
	 * @return void
	 */
	private function allow_injected_script( $script_node, $content ): void {
		if ( 'nonce' === $this->inline_scripts_mode ) {
			$script_node->setAttribute( 'nonce', $this->page_nonce );
			return;
		}
		$hashes                      = $this->get_hashes( $content, true );
		$in_use                      = $hashes['in_use'];
		$this->csp_local_whitelist[] = array(
			'directive' => 'script-src',
			'source'    => $in_use . '-' . $hashes[ $in_use ],
		);
	}

	/**
	 * Injects the created internal CSS and whitelists it
	 *
	 * Since 1.4.0 it also appends to <body> the script that applies the style attributes
	 * as inline styles (ils_script()).
	 *
	 * @since 1.0.0
	 * @access private
	 * @return void
	 */
	private function inject_inline_style(): void {
		if ( $this->injected_inline_style ) {
			$content = $this->injected_inline_style;

			$style_node = $this->domdocument->createElement( 'style' );
			$style_node->setAttribute( 'type', 'text/css' );
			$style_node->setAttribute( 'id', 'nunil-internal-stylesheet' );
			$style_node->setAttribute( 'title', 'nunil-internal-stylesheet' );
			if ( 'nonce' === $this->inline_scripts_mode ) {
				$style_node->setAttribute( 'nonce', $this->page_nonce );
			}

			$style_node->appendChild( $this->domdocument->createTextNode( $content ) );

			if ( 'nonce' !== $this->inline_scripts_mode ) {
				$hashes = $this->get_hashes( $content, false );
				$in_use = $hashes['in_use'];

				$this->csp_local_whitelist[] = array(
					'directive' => 'style-src',
					'source'    => $in_use . '-' . $hashes[ $in_use ],
				);
			}
			$head_node_list = $this->domdocument->getElementsByTagName( 'head' );
			if ( 0 < $head_node_list->length ) {
				$head_node = $head_node_list->item( 0 );
				if ( ! is_null( $head_node ) ) {
					$head_node->appendChild( $style_node );
				}
			}
		}

		$script = $this->ils_script();
		if ( '' !== $script ) {
			$script_node = $this->domdocument->createElement( 'script' );
			$script_node->setAttribute( 'type', 'text/javascript' );
			$script_node->appendChild( $this->domdocument->createTextNode( $script ) );
			$this->allow_injected_script( $script_node, $script );

			$body_node = $this->domdocument->getElementsByTagName( 'body' );
			if ( 0 < $body_node->length ) {
				$body_node = $body_node->item( 0 );
			}
			if ( ! is_null( $body_node ) ) {
				if ( is_a( $body_node, '\DOMElement' ) || is_a( $body_node, '\Dom\Element' ) ) {
					$body_node->appendChild( $script_node );
				}
			}
		}
	}

	/**
	 * Calculates the hash used to look up and to allow a content
	 *
	 * Only the algorithm in use (inline_scripts_mode; sha256 in nonce mode) is calculated:
	 * it is the only one used for the whitelist lookup, for the CSP sources and for the
	 * database lookups of the deferred jobs. The insertion of a new row in the database
	 * calculates all the hashes from the content.
	 * The keys of the other algorithms are empty strings.
	 *
	 * @since 1.0.0
	 * @since 1.4.0 Only the hash of the algorithm in use is calculated.
	 * @param string $content The content to hash.
	 * @param bool   $utf8 Convert (true) the string to UTF8, before calculating hash.
	 * @return array{sha256: string, sha384: string, sha512: string, in_use: string}
	 */
	private function get_hashes( $content, $utf8 = false ) {
		$fhash = $this->inline_scripts_mode;
		if ( 'nonce' === $fhash ) {
			$fhash = 'sha256';
		}
		$hashes = array(
			'sha256' => '',
			'sha384' => '',
			'sha512' => '',
			'in_use' => $fhash,
		);
		if ( isset( $hashes[ $fhash ] ) && 'in_use' !== $fhash ) {
			$hash             = self::calculate_hash( $fhash, $content, $utf8 );
			$hashes[ $fhash ] = $hash ? $hash : '';
		}
		return $hashes;
	}
}
